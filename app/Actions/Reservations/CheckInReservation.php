<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Exceptions\Reservations\RoomNotReadyException;
use App\Http\Middleware\EnsureOwnerPortalAccess;
use App\Models\PropertyPolicy;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\Unit;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\HousekeepingService;
use App\Services\MaintenanceService;
use App\Support\Events\AuditEventRecorder;
use App\Support\Events\DomainEventRecorder;
use App\Support\Inventory\RoomCapacity;
use App\Support\Reservations\ReservationStage;
use App\Support\Reservations\ReservationStatusLabel;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Checks a reservation in. Like {@see CheckOutReservation}, this is a pure reservation STATE
 * transition — the nights were already occupied at booking time, so check-in frees/consumes no
 * inventory: it NEVER goes through AssignmentService and never touches availability. Emits
 * `reservation.checked_in` post-commit (no listener acts on it today — it's semantic-layer /
 * audit context). Idempotent.
 */
class CheckInReservation
{
    public function __construct(
        private DomainEventRecorder $domainEvents,
        private AuditEventRecorder $audit,
    ) {}

    public function handle(Reservation $reservation, ?User $by = null): Reservation
    {
        if ($reservation->status === 'checked_in') {
            return $reservation; // idempotent
        }

        $this->assertTransition($reservation);
        $this->assertRoomsReady($reservation);

        $fromStatus = (string) $reservation->status;

        // ⚠️ MEASURED HERE, IN THE WRITER, SO EVERY CALLER RECORDS IT — not in the controller that happens to
        // warn today. The warning is one surface's affordance and can be skipped, bypassed or reached by a
        // caller that never renders a screen; the RECORD of how early the stay was started must not depend on
        // which door was used. ⚠️ It is recorded, never refused: see the config note — warning, not control.
        $daysEarly = self::daysEarly($reservation);

        DB::transaction(function () use ($reservation, $fromStatus, $by): void {
            $reservation->update(['status' => 'checked_in']);

            ReservationStatusHistory::create([
                'reservation_id' => $reservation->getKey(),
                'from_status' => $fromStatus,
                'to_status' => 'checked_in',
                'changed_by' => $by?->getKey() ?? Auth::id(),
                'created_at' => now(),
            ]);
        });

        $this->domainEvents->record('reservation.checked_in', $reservation, [
            'property_id' => $reservation->property_id,
        ]);
        // ⚠️ `days_early` IS ON EVERY ROW, INCLUDING THE ZEROES — deliberately. A field that appears only on
        // the unusual case cannot be read as "this one was on time": its absence would be ambiguous between
        // "arrived on the day" and "written before this field existed". PII-safe (#28): an integer.
        $this->audit->record('reservation.checked_in', $reservation,
            ['status' => $fromStatus],
            ['status' => 'checked_in', 'days_early' => $daysEarly],
        );

        return $reservation->refresh();
    }

    /**
     * ⚠️⚠️ VY-13 (audit of 2026-11-24, reproduced) — A GUEST IS CHECKED IN INTO A ROOM, AND INTO ONE THAT IS IN SERVICE.
     *
     * The only condition used to be the booking's status, so a stay with NO room on its line was checked in (a guest "in house" in no
     * room), and so was a stay whose room maintenance had closed. Both are refused here, in the writer, so every caller is covered —
     * the front desk, the walk-in, and anything with no screen at all.
     *
     * ⚠️ "NOT READY" MEANS CLOSED, NOT DIRTY. The refusal reads {@see Unit::UNBOOKABLE_CONDITIONS} — the codebase's own declaration of
     * a room no stay may land on. A room that is merely not cleaned yet is the desk's call (an early arrival leaves their bags), and a
     * PAUSED unit deliberately keeps the stays already on it ({@see RoomCapacity}); neither is refused.
     * ⚠️ Every ACTIVE line is checked: a stay of two rooms is not checked in while one of them is missing or closed.
     *
     * @throws RoomNotReadyException
     */
    private function assertRoomsReady(Reservation $reservation): void
    {
        $problems = [];
        $lines = $reservation->reservationUnits()->where('status', 'active')->with('unit')->get();
        // ⚠️⚠️ D-VY27-CHECKIN (found 2026-11-25 building VY-27; fixed the same day) — A PROPERTY THAT ASKS FOR AN INSPECTION BY A SECOND
        //    PERSON has chosen the stricter process: its rooms are checked by someone other than the cleaner BEFORE a guest gets them. So
        //    there, and only there, check-in also needs the room marked "inspected". Everywhere else a not-yet-cleaned room stays the
        //    desk's call, exactly as VY-13 ruled.
        $inspectionFirst = (bool) PropertyPolicy::query()->where('property_id', $reservation->property_id)->value('inspection_by_second_person');

        foreach ($lines as $line) {
            $unit = $line->unit;
            if (! $unit instanceof Unit) {
                $problems[] = __('operator/check-in-blocked.no_room');
            } elseif (in_array((string) $unit->condition_status, Unit::UNBOOKABLE_CONDITIONS, true)) {
                $name = trim((string) $unit->name);
                $problems[] = __('operator/check-in-blocked.out_of_service', ['room' => $name !== '' ? $name : (string) $unit->code]);
            } elseif ($inspectionFirst && (string) $unit->housekeeping_status !== 'inspected') {
                $name = trim((string) $unit->name);
                $problems[] = __('operator/check-in-blocked.not_inspected', ['room' => $name !== '' ? $name : (string) $unit->code]);
            }
        }

        // A booking with no active line at all has no room either.
        if ($lines->isEmpty()) {
            $problems[] = __('operator/check-in-blocked.no_room');
        }

        if ($problems !== []) {
            throw new RoomNotReadyException(array_values(array_unique($problems)));
        }
    }

    /**
     * Whole days between today and the reservation's arrival date — 0 on the day itself or any day after it.
     *
     * ⚠️⚠️ THE ONE definition of "early", read by BOTH the confirmation screen and the audit row. Two copies
     * of this arithmetic would let the screen warn about a number the record does not contain, which is the
     * drift this codebase removes wherever it finds it.
     *
     * ⚠️ IT USES THE SAME SERVER-TIME "TODAY" AS THE FRONT DESK AND {@see ReservationStage}, ON PURPOSE AND
     * NOT BY OVERSIGHT. The honest "today" for a guest-facing day boundary is the PROPERTY's timezone, and
     * nothing in the app yet honours that — `ReservationStage::today()` documents the gap and says the
     * surfaces must be fixed together. Introducing a third, divergent "today" here would make this warning
     * disagree with the board the operator is looking at while they read it, which is worse than sharing a
     * known-imperfect definition. ⚠️ The consequence is bounded because this is a WARNING: at worst a
     * property whose local day has rolled sees a confirmation one day early or late, and passes it.
     */
    public static function daysEarly(Reservation $reservation, ?CarbonInterface $today = null): int
    {
        $arrival = CarbonImmutable::parse((string) $reservation->check_in)->startOfDay();
        $now = CarbonImmutable::parse($today ?? CarbonImmutable::today())->startOfDay();

        return (int) max(0, $now->diffInDays($arrival, false));
    }

    /** Does this check-in warrant the confirmation step? {@see config('reservations.early_check_in_warning_days')}. */
    public static function isUnusuallyEarly(Reservation $reservation, ?CarbonInterface $today = null): bool
    {
        return self::daysEarly($reservation, $today) > (int) config('reservations.early_check_in_warning_days', 1);
    }

    /**
     * ⚠️ THE LADDER'S BOUND (F-18) — the SOURCE-state check this action never had. Same shape as
     * {@see MaintenanceService::assertTransition()} and {@see HousekeepingService},
     * placed in the layer that performs the WRITE: the controller's own check bounds the HTTP surface only,
     * and this project's doctrine is that a data bound belongs here "because services are called by jobs/tests
     * with no user". 🔬 Measured before the fix: a **cancelled** reservation was driven to `checked_in`.
     *
     * ⚠️ THE MAP IS DERIVED, NOT INVENTED. `confirmed` is the only source both live callers permit
     * (FrontDeskActionController and the walk-in path each require exactly `confirmed`), and
     * {@see AssignmentService::TERMINAL_STATUSES} is the codebase's own declaration that
     * `cancelled`, `no_show` and `checked_out` are END states — so walking back out of one is refused here
     * on the product's existing semantics rather than on a policy invented in this guard.
     * ⚠️ `checked_in → checked_in` never reaches this: the idempotent return above handles it, unchanged.
     * ⚠️ Whether a terminal state should EVER be reversible is a founder ruling — see docs/STATUS-LADDERS.md.
     */
    private const ALLOWED_FROM = ['confirmed'];

    /**
     * ⚠️⚠️ EXTENDED BY THE FOUNDER, 2026-09-19 — R1 COVERS `no_show` TOO (F-60). The ruling's reasoning was
     * always an AVAILABILITY argument, and 🔬 it is literally true of a no-show: `markNoShow()` funnels
     * through `AssignmentService::terminate()`, which RELEASES THE LINE — measured, `availability.sold` over
     * the stay went 2 → 0 — and records a domain event `EnqueueAriPushOnInventoryChange` subscribes to, so
     * the freed nights may already have been pushed to the channels. **Permitting the transition would be a
     * re-booking against inventory that may no longer exist.** Only the ruling's TEXT named `cancelled`; the
     * refusal itself was already correct and is unchanged.
     *
     * ⚠️⚠️ THE MESSAGES ARE NOW SPLIT, AND THE `no_show` ARM NAMES A ROUTE THAT WAS DRIVEN BEFORE IT WAS
     * NAMED. 🔬 Measured 2026-09-19: **reschedule is NOT a way out** — `AssignmentService::reschedule()`
     * refuses with *"Only an active reservation line can be rescheduled"* because the line is no longer
     * active. 🔬 **A new reservation IS** — booking the same nights for the same guest succeeded and took
     * `availability.sold` back 0 → 2. 🔬 The cost was measured too: the no-show keeps its own folio (a 5,000
     * minor-unit fee survived it) and the guest ends with two reservations.
     *
     * ⚠️ **A refusal that names a route which does not exist is worse than one that names none** — it sends a
     * night receptionist hunting for a button nobody built, at 2am, with a guest at the desk. "New
     * reservation" is the front desk's own label for the control (`app.reservations.store`).
     *
     * ⚠️⚠️ RULED BY THE FOUNDER, 2026-09-19 — R1: `cancelled` → `checked_in` STAYS REFUSED. A cancelled
     * booking cannot be revived into an occupied stay: the room may already have been resold, and reinstating
     * one is an AVAILABILITY question, not a status write. ⚠️ The refusal was already correct — this ruling
     * changed no behaviour. What it changed is the MESSAGE: a front desk facing a guest who is standing there
     * needs to be told what to do, not only what they may not do.
     *
     * ⚠️⚠️ CORRECTED 2026-09-22 — THIS SAID R3 "is NOT built" FOR EIGHT DAYS AFTER IT WAS BUILT. R3
     * (`checked_out → checked_in`) shipped in FIX 34 as {@see ReverseCheckOut}, routed at
     * `front-desk/{reservation}/reverse-checkout`. The stated obstacle — that the undo cannot honestly
     * reverse the review email the checkout already sent — was real and was *answered*: the founder ruled
     * RECORD THE SEND, THEN REVERSE AND DISCLOSE, and `guest_review_invites` now records every outcome.
     *
     * ⚠️ **A DOCBLOCK THAT SAYS SOMETHING IS UNBUILT AFTER IT SHIPS SENDS THE NEXT READER TO BUILD IT AGAIN**
     * — and this one sat directly above the guard a reader consults before touching the ladder. Swept when
     * its sibling R9 was built; 🔬 the sweep found exactly one other "never built" claim in `app/`
     * ({@see EnsureOwnerPortalAccess}), which is correct historical prose about the
     * gap that middleware closed. ⚠️ Not a family — measured, not assumed.
     *
     * ⚠️ A plain check-in still may NOT reverse a checkout: that is {@see ReverseCheckOut}'s own named
     * operation, with its own disclosure. See docs/STATUS-LADDERS.md.
     */
    private function assertTransition(Reservation $reservation): void
    {
        $from = (string) $reservation->status;

        if (in_array($from, self::ALLOWED_FROM, true)) {
            return;
        }

        throw new RuntimeException(match ($from) {
            // ⚠️ R1 — F-18's exact shape: a rolled-back probe once revived a cancelled booking this way.
            'cancelled' => __('php/actions/reservations/check_in_reservation.refused_cancelled'),

            // ⚠️⚠️ R1 EXTENDED TO `no_show` (F-60). The route below was DRIVEN before it was named.
            'no_show' => __('php/actions/reservations/check_in_reservation.refused_no_show'),
            'checked_out' => __('php/actions/reservations/check_in_reservation.refused_checked_out'),

            // ⚠️⚠️ R5 (F-60) — REFUSE, AND NAME THE WAY OUT, exactly as R1's arms do. ⚠️ THE ROUTE WAS BUILT
            // AND DRIVEN BEFORE THIS SENTENCE NAMED IT (FIX 54): when the ruling was first put, the proposed
            // copy pointed at a confirm route that 🔬 DID NOT EXIST — sixteen operator POST routes touched a
            // reservation and not one promoted it. Naming it then would have shipped a dead end.
            //
            // ⚠️ "Confirm hold" is the SHIPPED LABEL — read out of the reservation-detail view, not a
            // description of the control invented here. If that button is ever renamed, this sentence
            // becomes a lie about the product's own UI; ReservationLadderTest reads the label from the
            // blade and pins the two together, so that cannot happen silently.
            //
            // ⚠️⚠️ AND THE COPY STATES WHY IT CANNOT FAIL, which is the part a receptionist needs: 🔬 the hold
            // already occupies the nights (`availability.sold` 0 → 2 at create, unchanged at confirm), so
            // confirming converts what is held and takes nothing further. Unlike the `no_show` arm — where the
            // nights were RELEASED and a new booking must re-check availability — there is nothing here that
            // can be lost to another guest in between.
            'tentative' => __('php/actions/reservations/check_in_reservation.refused_tentative'),

            // ⚠️ `enquiry` DELIBERATELY GETS NO ARM AND NO COPY. 🔬 Nothing in this application writes that
            // status — it exists in the enum and in display labels and no code path produces it — so a
            // sentence naming a route out of it would describe a journey no guest can be on. Recorded as a
            // ruling in docs/STATUS-LADDERS.md: do not "fix" the missing enquiry flow.
            default => __('php/actions/reservations/check_in_reservation.refused_other', ['status' => ReservationStatusLabel::for((string) $from)]),
        });
    }
}
