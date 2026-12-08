<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\Booking\InventoryOversoldException;
use App\Models\Availability;
use App\Models\Unit;
use App\Support\Events\AuditEventRecorder;
use App\Support\Events\DomainEventRecorder;
use App\Support\Inventory\RoomCapacity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * OWNER UNIT-STATUS control (Wave C · GATE 3 · ⚠️ affects availability). The owner PAUSES (snoozes) or RESUMES
 * one of their OWN units. A pause sets `units.is_active = false` and RECOMPUTES the room type's availability
 * through the certified {@see AvailabilityService} — which counts only `is_active = true` units into `total`, so a
 * paused unit's capacity is genuinely removed and NEW bookings for it are refused (existing reservations stay).
 * This is a REAL effect on availability, not a label; resume restores it. Owner-scoped: the caller resolves the
 * unit under OwnerScope (it's the owner's OWN unit), and every change is audited.
 *
 * A pause NEVER touches another party — it only removes the owner's own physical unit's capacity (the operator's /
 * another owner's units in the same room type keep theirs). It does not cancel existing bookings (append-only #7).
 */
class OwnerUnitStatusService
{
    /** How far forward to recompute availability when pausing/resuming (the bookable window). */
    private const WINDOW_DAYS = 365;

    public function __construct(
        private AvailabilityService $availability,
        private AuditEventRecorder $audit,
        private DomainEventRecorder $domainEvents,
    ) {}

    /** Pause the unit — un-list it + recompute so its capacity is removed (new bookings refused). */
    public function pause(Unit $unit, ?string $actorId = null): void
    {
        $this->setActive($unit, false, 'owner.unit_paused', $actorId);
    }

    /** Resume the unit — re-list it + recompute so its capacity is restored. */
    public function resume(Unit $unit, ?string $actorId = null): void
    {
        $this->setActive($unit, true, 'owner.unit_resumed', $actorId);
    }

    /**
     * ⚠️ THE OPERATOR'S ENTRANCE TO THE SAME MECHANISM (F-6). An operator could create a unit and never take
     * it out of service: no update route, no delete route, no Livewire action — while this service already
     * removed a unit's capacity correctly for OWNERS. Rather than write a second `is_active` writer, both
     * realms now share this one: the availability recompute, the idempotent no-op and the audit row are
     * defined once and cannot drift (§N.8f).
     *
     * ⚠️ THE EVENT NAME IS THE ONLY DIFFERENCE, and it is not cosmetic — recording an operator's action as
     * `owner.unit_paused` would put the wrong realm in the trail that FIX 05 built to answer "who did this".
     *
     * ⚠️ SCOPE IS THE CALLER'S JOB, unchanged: the owner path resolves the unit under OwnerScope, the
     * operator path under the tenant scope. This method adds no scoping of its own and removes none.
     */
    public function deactivateByOperator(Unit $unit, ?string $actorId = null): void
    {
        $this->setActive($unit, false, self::operatorEvent(false), $actorId);
    }

    /** The operator's resume — see {@see deactivateByOperator()}. */
    public function reactivateByOperator(Unit $unit, ?string $actorId = null): void
    {
        $this->setActive($unit, true, self::operatorEvent(true), $actorId);
    }

    /**
     * SEVERAL UNITS AT ONCE — the operator's select mode on the Units page (2026-09-30). Each unit gets exactly what the
     * single action gives it (the same write, the same audit row, the same event name), and a unit already in the asked-for
     * state is left alone and counted.
     *
     * ⚠️ THE RECOMPUTE RUNS ONCE PER ROOM TYPE, AFTER EVERY UNIT HAS MOVED — not once per unit. It covers the WHOLE room
     * type for a year of nights and reads its units as they stand, so N units of one type recomputed N times is N copies of
     * the same work: 🔬 one recompute measured ~0.5 s and 1,098 queries locally, so a page of 100 selected units ran ~100 of
     * them — long enough to be cut off part-way on the shared host (found by the independent review).
     *
     * ⚠️ ALL OR NOTHING: one transaction. A failure — or a request cut off — leaves every unit and the audit trail as they
     * were, never half the selection paused with no notice saying which half.
     *
     * @param  iterable<Unit>  $units  already resolved inside the actor's accessible properties (the caller's job)
     * @return array{changed: int, already: int}
     */
    public function setManyByOperator(iterable $units, bool $active, ?string $actorId = null): array
    {
        return DB::transaction(function () use ($units, $active, $actorId): array {
            [$changed, $already, $roomTypes] = [0, 0, []];

            foreach ($units as $unit) {
                if ((bool) $unit->is_active === $active) {
                    $already++;

                    continue;
                }
                if (! $active) {
                    $this->assertPauseLeavesRooms($unit);   // ⚠️ D-VY03 — one that would oversell rolls the WHOLE selection back
                }
                $unit->forceFill(['is_active' => $active])->save();
                $this->record($unit, $active, self::operatorEvent($active), $actorId);
                $roomTypes[(string) $unit->room_type_id] = true;
                $changed++;
            }

            foreach (array_keys($roomTypes) as $roomTypeId) {
                $this->recompute((string) $roomTypeId);
            }

            return ['changed' => $changed, 'already' => $already];
        });
    }

    private function setActive(Unit $unit, bool $active, string $event, ?string $actorId): void
    {
        if ((bool) $unit->is_active === $active) {
            return;   // already in the desired state — nothing to do (idempotent)
        }

        // ⚠️ D-UNIT-SINGLE-TXN (2026-11-11, his "do all"): ONE TRANSACTION. The flag, the recomputed availability and the audit row
        // used to be three separate commits — a failure in the recompute left the unit flipped with stale availability and no audit
        // row. Now all three happen, or none does (the bulk action already worked this way; the owner portal's pause shares THIS path).
        DB::transaction(function () use ($unit, $active, $event, $actorId): void {
            // ⚠️ LOCK ORDER. A booking (AssignmentService) locks the room type's availability rows in date order FIRST, then writes
            // `reservation_units`, whose foreign key takes a shared lock on the units row. This write used to take the units row first
            // and the availability rows second — in one transaction that is the opposite order, and a booking of this room type racing
            // a pause could deadlock (InnoDB aborts one side, error 1213, a 500). So the availability rows are locked first, in the same
            // order, and only then the unit. Cost: bookings of this room type wait for the recompute (~0.5 s measured).
            $today = Carbon::today();
            Availability::query()
                ->where('room_type_id', (string) $unit->room_type_id)
                ->whereBetween('date', [$today->toDateString(), $today->copy()->addDays(self::WINDOW_DAYS)->toDateString()])
                ->orderBy('date')
                ->lockForUpdate()
                ->get(['id']);

            if (! $active) {
                $this->assertPauseLeavesRooms($unit);
            }
            $unit->forceFill(['is_active' => $active])->save();
            $this->recompute((string) $unit->room_type_id);
            $this->record($unit, $active, $event, $actorId);
        });
    }

    /**
     * ⚠️⚠️ D-VY03-NOT-EXAMINED (closed 2026-11-25) — A PAUSE MAY NOT LEAVE MORE BOOKINGS THAN ROOMS. The stays already seated on this
     * unit keep it (a pause never touches them — the founder's own question about those is untouched); what is checked is the bookings
     * with NO room yet, which count on the room type's capacity. Read under the availability rows' lock (taken just before, in the same
     * order a booking takes them), so a booking cannot land in between. Refused with the figures, nothing written — for the owner's
     * pause, the operator's, and each unit of a bulk pause alike.
     *
     * @throws InventoryOversoldException
     */
    private function assertPauseLeavesRooms(Unit $unit): void
    {
        $impact = RoomCapacity::ifPaused((string) $unit->room_type_id, (string) $unit->getKey(), Carbon::today(), null, lock: true);
        if ($impact['nights'] > 0) {
            throw InventoryOversoldException::forImpact('Pausing unit '.$unit->code, $impact, (string) $unit->code);
        }
    }

    /** The operator realm's event names — one place, so the single and the bulk action cannot drift apart. */
    private static function operatorEvent(bool $active): string
    {
        return $active ? 'unit.reactivated' : 'unit.deactivated';
    }

    /** Recompute the room type's availability across the bookable window so `total` reflects the change now. */
    private function recompute(string $roomTypeId): void
    {
        $today = Carbon::today();
        $this->availability->recompute(
            $roomTypeId,
            $today->toDateString(),
            $today->copy()->addDays(self::WINDOW_DAYS)->toDateString(),
        );
    }

    private function record(Unit $unit, bool $active, string $event, ?string $actorId): void
    {
        // ⚠️ VY-19 (Release 2 · C) — A PAUSE CHANGES WHAT THE CHANNELS MAY SELL, so it records a DOMAIN event as well as the audit
        // row. Before this, a pause wrote the audit row only, and the channel push listens to domain events: a paused unit stayed on
        // sale on Booking.com / Airbnb until something else happened to push that room type. Named `unit.paused` / `unit.resumed`
        // (the same for both realms — the realm is in the audit row), NOT `unit.deactivated`: the availability-recompute listener
        // hears that name and would run the year-long recompute a second time, which this service has just done under its lock.
        // The range is the window the recompute covered.
        $today = Carbon::today();
        $this->domainEvents->record($active ? 'unit.resumed' : 'unit.paused', $unit, [
            'room_type_id' => (string) $unit->room_type_id,
            'start_date' => $today->toDateString(),
            'end_date' => $today->copy()->addDays(self::WINDOW_DAYS)->toDateString(),
        ]);

        // ⚠️ `$actorId` WAS ACCEPTED AND THEN DROPPED — found while wiring the operator entrance (F-6). The
        // recorder falls back to auth()->user(), which resolves over HTTP, so the trail was correct for both
        // realms' real callers; but a job or console caller passing an actor explicitly would have written a
        // NULL actor, which is precisely what FIX 05 established closes nothing. Passing it through costs a
        // line and makes the parameter mean what its name says.
        $this->audit->record(
            $event,
            $unit,
            ['is_active' => ! $active],
            ['is_active' => $active],
            actorType: $actorId !== null ? 'user' : null,
            actorId: $actorId,
        );
    }
}
