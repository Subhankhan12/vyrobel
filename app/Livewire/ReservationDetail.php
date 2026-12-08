<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Http\Controllers\Guest\GuestCheckinController;
use App\Http\Controllers\Operator\GuestIdDocumentController;
use App\Http\Controllers\Operator\ReservationCreateController;
use App\Http\Controllers\Operator\ReservationLifecycleController;
use App\Livewire\Operator\Concerns\FormatsOperatorData;
use App\Models\AuditEvent;
use App\Models\CompanyAccount;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Models\InventoryBlock;
use App\Models\Payment;
use App\Models\PropertyPolicy;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\ReservationUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\FolioService;
use App\Support\Folio\FolioTotals;
use App\Support\I18n\LocalDate;
use App\Support\Payments\FolioCardPage;
use App\Support\Property\PropertyScope;
use App\Support\Reservations\CancellationReason;
use App\Support\Reservations\ReservationStage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Operator Reservation Detail — one reservation + its folio (design pass · Operator Screen 4). Styled
 * from the catalogued "Operator Reservation Detail" design onto the SAME operator design system as
 * Screens 1–3 (operator layout, <x-operator.shell>, FormatsOperatorData — reused, never redefined).
 * Presentation + the real folio money actions; NO change to FolioService, AssignmentService, the
 * append-only ledger, schema, or any guarantee — this component only READS.
 *
 * RMB rule: `{reservation}` is a plain string prop resolved in render() via a TENANT-SCOPED
 * findOrFail (after SetTenantForWebRequest) — a cross-org id 404s. Never a route-model-bound prop.
 *
 * THE FOLIO IS RENDERED AS THE REAL APPEND-ONLY LEDGER IT IS: every folio_item and every payment is
 * its own line, chronological — charges positive, payments negative, refunds their OWN offsetting
 * lines (a prior line is NEVER edited or struck; correct-by-reversal). Totals are derived from the
 * SAME rows and reconcile to the folio's cached figures to the cent. No line the ledger doesn't
 * contain is ever rendered (the owner-statement fake-fee precedent).
 *
 * TERMINAL STATES (Wave 2 · sub-gate 2). "Cancelled" and "No-show" are STATE VARIANTS of this screen,
 * not screens of their own — the design showed them as separate pages; they are one component in a
 * different real state. When `status` is terminal the screen adds a provenance panel built ONLY from
 * columns `terminate()` genuinely writes: `cancelled_at` (labelled per state — a no-show sets the SAME
 * shared column, so it reads "Marked no-show at", never "Cancelled at") and `cancellation_reason` (a
 * no-show HAS none — `markNoShow()` passes null — so the row is OMITTED, never filled with a dash or an
 * invented "guest never arrived"). The released-inventory claim is real and automatic: `terminate()` →
 * `releaseLine()` frees `sold`. Nothing else about the terminal state is asserted.
 *
 * Honesty triage (rule locked in DECISIONS.md 2026-07-11):
 *   • REAL     — guest name, stay summary, units, reservation status (real enum), and the folio ledger.
 *                Record payment + full refund are REAL and persist (append-only, via FolioService).
 *                CANCEL + MARK-NO-SHOW are REAL and persist through AssignmentService — the single
 *                inventory write path — via ReservationLifecycleController (POST → service → PRG).
 *                The status TIMELINE is the real `reservation_status_history` audit trail (actor
 *                included; "System" where `changed_by` is genuinely null, e.g. the OTA webhook).
 *                The cancellation POLICY is the real `property_policies.cancellation` JSON — this screen
 *                is its FIRST reader in the app. Rendered as CONFIGURED CONTEXT, never as a computed fee.
 *   • DERIVED  — charges / paid / balance totals, computed from the real ledger rows only. The lifecycle
 *                stage badge (ReservationStage — the shared resolver, so this screen can never disagree
 *                with the reservations list about the same booking).
 *   • DEFERRED — add charge, partial refund, void, capture-hold, modify / move room: shown real-looking
 *                but flagged "not yet available" — never a faked money move (move-room goes through the
 *                guarded AssignmentService; deferred like the rack drag). The cancellation FEE and the
 *                no-show FEE/WAIVER are disabled "Soon": no fee engine exists (locked decision 5 — it is
 *                a policy subsystem), so NO fee figure is ever rendered, computed or implied.
 *   • NO BACKEND — export / print: disabled "Soon". A deposit/pre-auth line shows ONLY when a real
 *                deposit_hold authorization exists — never a fabricated pre-auth.
 *   • Guest PII — name only; encrypted email/phone never rendered.
 *
 * NOT DONE, deliberately: the folio rails are NOT hidden on a terminal reservation, though the design
 * drops them behind a "Folio closed · read-only" lock. There is no folio close/void lifecycle — every folio
 * is `'open'` (Phase 0.2 REMOVED the never-written `'closed'`/`'void'` enum values rather than leave a lock
 * that could never engage). A cancelled booking can still genuinely need a refund settled. Revisit if
 * `FolioService::closeFolio()` is ever built — it would re-add `'closed'` WITH the guard that enforces it.
 */
#[Layout('components.layouts.operator')]
class ReservationDetail extends Component
{
    use FormatsOperatorData;

    #[Locked]
    public string $reservationId;

    public function mount(string $reservation): void
    {
        // ⚠️⚠️ VY-05 (2026-11-24, reproduced): the booking must be on a property the person can reach — checked HERE, once, because
        // `/livewire/update` does not activate the property context (a check in render() would 404 every wire update). A cross-org id,
        // or one on a property outside their allow-list, is a 404 before anything renders. The id is LOCKED so no later update can
        // point this page at another property's booking.
        app(PropertyScope::class)->reservation($reservation);

        $this->reservationId = $reservation;
    }

    /**
     * VY-18 (2026-11-24, his ruling "build the viewer") — the ID documents captured at online check-in for this booking: the type,
     * the day it arrived and where it stands. ⚠️ NOTHING from the image and no guest detail is read here — the image itself is a
     * separate, audited request ({@see GuestIdDocumentController::show()}). Empty for a role without `guest_documents.manage`, so
     * the card and its links are never rendered for someone the route would refuse (#30).
     *
     * @return list<array{id: string, type: string, received: string, status: string, status_label: string, tone: string}>
     */
    private function idDocuments(Reservation $reservation): array
    {
        if (auth()->user()?->can('guest_documents.manage') !== true) {
            return [];
        }

        return GuestDocument::query()
            ->where('reservation_id', $reservation->getKey())
            ->orderBy('created_at')
            ->get()
            ->map(function (GuestDocument $document): array {
                $status = (string) $document->verification_status;

                return [
                    'id' => (string) $document->getKey(),
                    'type' => $document->type === 'id_card' ? __('livewire/reservation-detail.id_type_card') : __('livewire/reservation-detail.id_type_passport'),
                    'received' => CarbonImmutable::parse($document->created_at)->translatedFormat(LocalDate::pattern('j M Y')),
                    'status' => $status,
                    'status_label' => match ($status) {
                        'verified' => __('livewire/reservation-detail.id_status_checked'),
                        'rejected' => __('livewire/reservation-detail.id_status_rejected'),
                        default => __('livewire/reservation-detail.id_status_pending'),
                    },
                    'tone' => match ($status) {
                        'verified' => 'confirmed',
                        'rejected' => 'cancelled',
                        default => 'pending',
                    },
                ];
            })
            ->values()
            ->all();
    }

    public function render(): View
    {
        $reservation = Reservation::query()
            ->with(['leadGuest', 'reservationUnits.roomType', 'reservationUnits.unit'])
            ->findOrFail($this->reservationId);   // tenant-scoped → cross-org 404

        $guest = $reservation->leadGuest;
        $name = $guest !== null ? trim(((string) $guest->first_name).' '.((string) $guest->last_name)) : '';
        $status = (string) $reservation->status;
        $meta = $this->reservationStatusMeta($status);
        $currency = (string) ($reservation->currency ?? 'EUR');

        $checkIn = CarbonImmutable::parse($reservation->check_in)->startOfDay();
        $checkOut = CarbonImmutable::parse($reservation->check_out)->startOfDay();

        $folioModel = Folio::query()
            ->where('reservation_id', $reservation->id)
            ->with(['items', 'payments.authorization'])
            ->first();

        $folio = $folioModel !== null ? $this->buildFolio($folioModel, $currency) : null;

        // ⚠️⚠️ THE UNDO FOR BILL-TO-ACCOUNT, AND IT BELONGS HERE RATHER THAN ON THE BOARD. The board is where
        //    the check-out REFUSAL is read, so that is where "bill it" goes; this screen is where the folio's
        //    STATE lives, so this is where "it is billed, and here is how to take it back" goes.
        // ⚠️ 🔬 `unbill-from-account` was not merely buttonless — it had no test either. **A billing action
        //    with no undo is a one-way door on a money path**, which is the exact lesson R7/R9 cost two passes.
        // ⚠️ #30 — gated on `folios.manage`, the SAME permission the route enforces.
        $billedToId = $folioModel?->billed_to_account_id;
        $billedTo = $billedToId !== null
            ? (string) (CompanyAccount::query()->whereKey($billedToId)->value('name') ?? __('php/livewire/reservation_detail.a_company_account'))
            : null;
        $canManageFolio = (bool) auth()->user()?->can('folios.manage');

        // The transition allow-lists are the WRITE PATH's own (public constants on the controller that
        // performs the mutation), never a second copy: a button this screen offers is exactly a transition
        // ReservationLifecycleController will accept, and it cannot drift out of step with it.
        //
        // …AND the actor's PERMISSION (2026-07-17). Both routes are now gated on `can:reservations.cancel`,
        // which e.g. Housekeeping does not hold. A button is offered only when BOTH are true — the state
        // permits the transition AND this user is allowed to make it. Either alone would render a control
        // that 403s or gets refused, which is the "UI must not invite a rejection" failure (#27's principle,
        // applied to authorization rather than to money).
        $mayTerminate = auth()->user()?->can('reservations.cancel') ?? false;
        $canCancel = $mayTerminate && in_array($status, ReservationLifecycleController::CANCELLABLE, true);
        $canNoShow = $mayTerminate && in_array($status, ReservationLifecycleController::NO_SHOWABLE, true);

        // ⚠️ R5 (F-60) — CONFIRM a tentative group hold. Gated on BOTH the state and the permission, the
        //    same rule as the two above: the UI must never invite a 403. ⚠️ `reservations.manage` is a
        //    DIFFERENT permission from `reservations.cancel`, so this asks its own question rather than
        //    reusing $mayTerminate — Housekeeping holds neither, but a role could hold one and not the other.
        $canConfirmHold = (auth()->user()?->can('reservations.manage') ?? false)
            && in_array($status, ReservationLifecycleController::CONFIRMABLE, true);

        // ⚠️⚠️ R3 / R9 — THE TWO REVERSALS, AND THE REASON THEY ARE HERE AT ALL (2026-09-22).
        //
        // ⚠️⚠️ BOTH CAPABILITIES EXISTED AND NEITHER COULD BE REACHED. `ReverseCheckOut` (R3) shipped
        // 2026-09-19, built, tested and pinned — and 🔬 no view has EVER linked its route, so for three days
        // no operator could invoke it. `ReverseCheckIn` (R9) shipped a pass later in the same state, which is
        // worse: R9 exists precisely to undo a mis-clicked check-in, so **the person in the trap could not
        // reach the way out**.
        //
        // ⚠️⚠️ THAT IS INVARIANT #30 READ BACKWARDS. #30 warns against a CONTROL with no permission — a button
        // that invites a 403. This was a PERMISSION WITH NO BUTTON, and nothing in the suite could notice:
        // every test drove the route directly, which is exactly what an operator cannot do.
        //
        // ⚠️ GATED ON PERMISSION ∧ STATUS, the same rule as every sibling above, and on the SAME permission as
        // each route (`reservations.checkin` / `reservations.checkout`) so the UI can never invite a 403.
        // 🔬 Measured rather than assumed: Housekeeping holds neither (4 permissions total), Front Desk holds
        // both. ⚠️ These are two DIFFERENT permissions and are asked separately — a role could hold one only.
        $canReverseCheckIn = (auth()->user()?->can('reservations.checkin') ?? false)
            && $status === 'checked_in';
        $canReverseCheckOut = (auth()->user()?->can('reservations.checkout') ?? false)
            && $status === 'checked_out';

        // Batch C · GATE 2 — a room MOVE is offered only on a non-terminal reservation (moving a cancelled /
        // no-show / checked-out stay is nonsensical). The write goes through AssignmentService::assignUnit,
        // which re-checks availability under a lock — so the free-unit list here is a UX nicety, never the
        // authority. #104 GATE 0 — the move route is now gated `reservations.assign`; gate the CONTROL on the
        // SAME permission so the UI never invites a 403 (the reservation detail is reachable by roles without it).
        $canMove = ! in_array($status, ['cancelled', 'no_show', 'checked_out'], true)
            && (bool) auth()->user()?->can('reservations.assign');

        return view('livewire.reservation-detail', [
            'viewer' => $this->viewer(),
            // VY-18 — the guest's ID documents for THIS booking, for a role that may open them (`guest_documents.manage`); [] otherwise.
            'idDocuments' => $this->idDocuments($reservation),
            // ⚠️ The mid-stay date only means something once the guest has arrived: before that the whole
            //    stay follows the unit and there are no nights to divide.
            'stayStarted' => CarbonImmutable::parse($reservation->check_in)->startOfDay()
                ->lessThanOrEqualTo(CarbonImmutable::now()->startOfDay()),
            'today' => CarbonImmutable::now()->toDateString(),
            'terminal' => $this->terminalState($reservation, $status, $meta),
            'timeline' => $this->timeline($reservation, $folioModel),
            // Cancellation policy is CONTEXT for a CANCELLATION — so it shows exactly where it is
            // meaningful: on a cancelled booking, or on one that can still be cancelled. Not on a
            // checked-out stay (noise), and deliberately NOT on a no-show: `property_policies.cancellation`
            // is the cancellation policy specifically, there is no no-show key in it, and captioning it at
            // a no-show would imply a no-show policy the property has not configured.
            'policy' => $canCancel || $status === 'cancelled' ? $this->cancellationPolicy($reservation) : null,
            'can_cancel' => $canCancel,
            // BOOKING TERMS (2026-11-14): the stored proof of what the guest accepted at checkout (a card renders only when one is on record).
            'termsRecord' => $reservation,
            'can_no_show' => $canNoShow,
            'can_confirm_hold' => $canConfirmHold,
            'billed_to' => $billedTo,
            'can_unbill_from_account' => $billedTo !== null && $canManageFolio,
            'can_reverse_check_in' => $canReverseCheckIn,
            'can_reverse_check_out' => $canReverseCheckOut,
            'notes' => $this->notes($reservation),
            'reservation' => [
                'id' => $reservation->id,
                'reference' => (string) $reservation->reference,
                'source' => $this->sourceLabel((string) $reservation->source),
                'status' => $status,
                'status_label' => $meta['label'],
                'tone' => $meta['tone'],
                'check_in' => $checkIn->translatedFormat(LocalDate::pattern('j M Y')),
                'check_out' => $checkOut->translatedFormat(LocalDate::pattern('j M Y')),
                'nights' => (int) $checkIn->diffInDays($checkOut),
                'guests' => (int) $reservation->adults + (int) $reservation->children,
                'currency' => $currency,
                'guest' => $name !== '' ? $name : null,
                // #104 GATE 1c — the honest form of the wireframe's guest card on this operational surface (#28
                // keeps it name-only): a cross-link to the Guests CRM, where the full profile + contact live.
                'guest_id' => $reservation->lead_guest_id !== null ? (string) $reservation->lead_guest_id : null,
            ],
            'units' => $reservation->reservationUnits->map(fn (ReservationUnit $line): array => [
                'id' => (string) $line->id,
                'room_type' => (string) $line->roomType->name,
                'unit' => $line->unit?->code,
                'check_in' => CarbonImmutable::parse($line->check_in)->translatedFormat(LocalDate::pattern('j M')),
                'check_out' => CarbonImmutable::parse($line->check_out)->translatedFormat(LocalDate::pattern('j M')),
                'status' => (string) $line->status,
                'status_label' => $this->unitStatusLabel((string) $line->status),
                'price' => $this->money((int) $line->price_minor, $currency),
                // Batch C — the SAME-room-type units free for this line's dates (the move picker). Only an
                // ACTIVE line on a non-terminal reservation can move.
                'move_targets' => ($canMove && $line->status === 'active') ? $this->freeSameTypeUnits($line) : [],
            ])->all(),
            'can_move' => $canMove,
            'charge_types' => [
                ['value' => 'add_on', 'label' => __('php/livewire/reservation_detail.charge_type_service')],
                ['value' => 'product', 'label' => __('php/livewire/reservation_detail.charge_type_product')],
                ['value' => 'fee', 'label' => __('php/livewire/reservation_detail.charge_type_fee')],
                ['value' => 'manual', 'label' => __('php/livewire/reservation_detail.charge_type_other')],
            ],
            // Batch C · GATE 3 — a per-render nonce for the payment form's idempotency: a double-click of the
            // SAME rendered form submits the SAME key → recorded ONCE; a genuine second payment is a new
            // render → a new key → recorded again. Deterministic per request (Str::uuid), never fabricated data.
            'payment_nonce' => (string) Str::uuid(),
            // The SAME per-render nonce discipline for the add-charge form (its own key so a payment + a charge from
            // the same page don't collide) — a duplicate add-charge submission records ONCE, a fresh render a new line.
            'charge_nonce' => (string) Str::uuid(),
            'folio' => $folio,
        ]);
    }

    /**
     * The SAME-room-type units free for this line's stay dates — the move picker's options (Batch C · GATE 2,
     * Q5: same-type only). A unit is offered when it is active, not the current unit, and has NO overlapping
     * active reservation_unit and NO overlapping inventory block over [check_in, check_out). This is only the
     * PICKER; {@see AssignmentService::assignUnit} re-checks under a `FOR UPDATE` lock on the write, so a race
     * can never let a move land on an occupied unit — the list is a convenience, the service is the guard.
     *
     * @return list<array{id: string, code: string}>
     */
    private function freeSameTypeUnits(ReservationUnit $line): array
    {
        $checkIn = CarbonImmutable::parse($line->check_in)->toDateString();
        $checkOut = CarbonImmutable::parse($line->check_out)->toDateString();

        return Unit::query()
            ->where('room_type_id', $line->room_type_id)
            ->where('id', '!=', $line->unit_id)
            ->where('is_active', '!=', false)
            ->orderBy('code')
            ->get()
            ->filter(function (Unit $unit) use ($line, $checkIn, $checkOut): bool {
                $occupied = ReservationUnit::query()
                    ->where('unit_id', $unit->id)
                    ->where('status', 'active')
                    ->where('id', '!=', $line->id)
                    ->whereDate('check_in', '<', $checkOut)
                    ->whereDate('check_out', '>', $checkIn)
                    ->exists();

                $blocked = InventoryBlock::query()
                    ->where('unit_id', $unit->id)
                    ->whereDate('start_date', '<', $checkOut)
                    ->whereDate('end_date', '>', $checkIn)
                    ->exists();

                return ! $occupied && ! $blocked;
            })
            ->map(fn (Unit $unit): array => ['id' => (string) $unit->id, 'code' => (string) $unit->code])
            ->values()
            ->all();
    }

    /**
     * The terminal-state provenance panel — ONLY for a genuinely terminal reservation, and built only
     * from what `AssignmentService::terminate()` actually writes.
     *
     * `cancelled_at` is a SHARED column: a no-show stamps it too. So it is labelled per state rather than
     * always "Cancelled at", which would misreport a no-show. `cancellation_reason` is rendered only when
     * genuinely set — `markNoShow()` stores none, so on a no-show the row is omitted entirely rather than
     * shown as "—" (a dash implies an empty field; the truth is there is no field).
     *
     * @param  array{label: string, tone: string}  $meta  the real status meta, already resolved by render()
     * @return array<string, mixed>|null
     */
    private function terminalState(Reservation $reservation, string $status, array $meta): ?array
    {
        if (! in_array($status, ['cancelled', 'no_show'], true)) {
            return null;
        }

        $isNoShow = $status === 'no_show';
        $reason = (string) CancellationReason::label($reservation->cancellation_reason);   // a system code in the reader's words (VY-23/26)

        // Both the status enum and the shared stage resolver land on CANCELLED here — consistent by
        // design, and taken from the shared resolver so this screen can never disagree with the list.
        $stageMeta = ReservationStage::meta(ReservationStage::for($reservation));

        return [
            'label' => $meta['label'],
            'tone' => $meta['tone'],
            'stage_label' => $stageMeta['label'],
            'stage_tone' => $stageMeta['tone'],
            // the view picks the banner's colour from this code, never from the label (rule 10)
            'is_no_show' => $isNoShow,
            'at_label' => $isNoShow ? __('php/livewire/reservation_detail.marked_no_show_at') : __('php/livewire/reservation_detail.cancelled_at'),
            'at' => $reservation->cancelled_at !== null
                ? CarbonImmutable::parse($reservation->cancelled_at)->translatedFormat(LocalDate::pattern('j M Y · H:i'))
                : null,
            'reason' => $reason !== '' ? $reason : null,
            // The ONE consequence that is real and automatic — terminate() → releaseLine() → sold−−.
            'released' => $isNoShow
                ? __('php/livewire/reservation_detail.released_no_show')
                : __('php/livewire/reservation_detail.released_cancelled'),
            // DEFERRED (locked decision 5): no fee engine exists. A LABEL only — never a figure.
            'fee_label' => $isNoShow ? __('php/livewire/reservation_detail.fee_no_show') : __('php/livewire/reservation_detail.fee_cancellation'),
        ];
    }

    /**
     * The REAL transition trail from `reservation_status_history` — written by AssignmentService on
     * booking + terminate, and by the CheckIn/CheckOut actions. Every label runs through
     * `reservationStatusMeta()` for BOTH sides, so the vocabulary is the real enum end-to-end.
     *
     * A null `from_status` is the first row (the booking) — rendered as the destination alone, with no
     * arrow: there is no "New"/"Created" status in the enum and this screen will not invent one. A null
     * `changed_by` is genuinely system-written (the OTA webhook cancels with no authenticated user) —
     * "System" reports that truthfully.
     *
     * @return list<array<string, mixed>>
     */
    private function timeline(Reservation $reservation, ?Folio $folioModel): array
    {
        // #104 GATE 1c — the trail was STATUS-ONLY; the money actions were already in `audit_events` (subject =
        // the Payment) but this screen never read them. Now it merges BOTH into one real who-did-what-when trail:
        // lifecycle transitions (reservation_status_history) + the reservation's payment events (recorded /
        // settled / refunded). No PII — actions, actors, and times only (#28); amounts stay in the folio ledger.
        $entries = [];

        // 1) Lifecycle transitions — through their OWN tenant-scoped model (the statusHistory relation carries no
        //    generics, so rows reached through it degrade to bare Model). ULID breaks a same-second tie.
        $rows = ReservationStatusHistory::query()
            ->where('reservation_id', $reservation->id)
            ->with('changedBy')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        foreach ($rows as $row) {
            $to = $this->reservationStatusMeta((string) $row->to_status)['label'];
            $from = $row->from_status !== null ? $this->reservationStatusMeta((string) $row->from_status)['label'] : null;
            $actor = $row->changedBy;
            $entries[] = [
                'ts' => CarbonImmutable::parse($row->created_at),
                'sort' => (string) $row->id,
                'label' => $from !== null ? __('php/livewire/reservation_detail.transition', ['from' => $from, 'to' => $to]) : $to,
                'actor' => $actor instanceof User ? (string) $actor->name : __('php/livewire/reservation_detail.system'),
                'reason' => CancellationReason::label($row->reason),
                'is_money' => false,
            ];
        }

        // 2) Money actions on THIS reservation's payments — the real audit_events the status-only trail missed.
        $paymentIds = $folioModel?->payments->pluck('id')->all() ?? [];
        if ($paymentIds !== []) {
            $events = AuditEvent::query()
                ->where('subject_type', (new Payment)->getMorphClass())
                ->whereIn('subject_id', $paymentIds)
                ->whereIn('action', ['payment.recorded', 'payment.settled', 'payment.refunded'])
                ->orderBy('created_at')
                ->get();
            /** @var array<string, string> $names */
            $names = User::query()->whereIn('id', $events->pluck('actor_id')->filter()->all())->pluck('name', 'id')->all();
            foreach ($events as $event) {
                $label = match ((string) $event->action) {
                    'payment.recorded' => __('php/livewire/reservation_detail.action_payment_recorded'),
                    'payment.settled' => __('php/livewire/reservation_detail.action_payment_settled'),
                    'payment.refunded' => __('php/livewire/reservation_detail.action_payment_refunded'),
                    default => ucfirst(str_replace('payment.', '', (string) $event->action)),
                };
                $actorId = $event->actor_id !== null ? (string) $event->actor_id : null;
                $entries[] = [
                    'ts' => CarbonImmutable::parse($event->created_at),
                    'sort' => (string) $event->getKey(),
                    'label' => $label,
                    'actor' => $actorId !== null ? ($names[$actorId] ?? __('php/livewire/reservation_detail.a_team_member')) : __('php/livewire/reservation_detail.system'),
                    'reason' => null,
                    'is_money' => true,
                ];
            }
        }

        // Merge oldest-first; a same-timestamp tie falls back to the monotonic sort key.
        usort($entries, fn (array $a, array $b): int => $a['ts']->eq($b['ts']) ? ($a['sort'] <=> $b['sort']) : ($a['ts']->lt($b['ts']) ? -1 : 1));

        return array_map(fn (array $e): array => [
            'label' => $e['label'],
            'at' => $e['ts']->translatedFormat(LocalDate::pattern('j M Y · H:i')),
            'actor' => $e['actor'],
            'reason' => $e['reason'],
            'is_money' => $e['is_money'],
        ], $entries);
    }

    /**
     * The reservation's REAL free-text notes — the wireframe's "Notes & requests" card.
     *
     * ⚠️ THESE WERE WRITE-ONLY (wireframe-parity sweep · WAVE 2 · S2). Three paths write them and NO view
     * rendered either column: the guest's arrival note from online check-in
     * ({@see GuestCheckinController}) and both notes an operator types on New
     * Reservation ({@see ReservationCreateController}). So a guest asked for a
     * cot and no member of staff could ever see it, and the operator's own internal team note was equally lost.
     *
     * 🪤 REAL notes only. The wireframe's sample notes ("Late checkout requested", "High floor") and its "Add
     * note" button are NOT rendered: reservations have no polymorphic note-write path, and an inert button
     * asserting a capability that does not exist is exactly the false-copy pattern this wave removes. An empty
     * card is omitted entirely rather than shown as a shell.
     *
     * 🔒 OPERATOR-ONLY. `/app` is gated by EnsureBackOfficeAccess, so no owner or guest reaches this. The
     * internal note in particular is staff-authored context and must never surface on an owner or guest
     * surface (#28). Both columns are already cleared by {@see Guest::anonymize()} (audit H5).
     *
     * @return list<array{kind: string, label: string, body: string}>
     */
    private function notes(Reservation $reservation): array
    {
        $notes = [];

        $guestNote = trim((string) ($reservation->notes_guest ?? ''));
        if ($guestNote !== '') {
            $notes[] = ['kind' => 'guest', 'label' => __('php/livewire/reservation_detail.note_from_guest'), 'body' => $guestNote];
        }

        $internalNote = trim((string) ($reservation->notes_internal ?? ''));
        if ($internalNote !== '') {
            $notes[] = ['kind' => 'internal', 'label' => __('php/livewire/reservation_detail.note_internal'), 'body' => $internalNote];
        }

        return $notes;
    }

    /**
     * The property's CONFIGURED cancellation policy — the real `property_policies.cancellation` JSON.
     * This screen is its first reader in the app (nothing else has ever read the column).
     *
     * ⚠️ THIS IS CONTEXT, NOT A FEE. No fee engine exists (locked decision 5), so nothing here is
     * computed against this stay: it reports what is on file, and the copy says so. The JSON has no
     * defined contract — only DemoSeeder writes it, as `{"type": "flexible", "free_until_days": 2}` — so
     * ONLY those two genuinely-present keys are rendered; an unknown key is not guessed at, and a missing
     * or empty policy returns null (the panel disappears rather than showing an empty shell).
     *
     * @return array<string, string>|null
     */
    private function cancellationPolicy(Reservation $reservation): ?array
    {
        // Read through PropertyPolicy's own tenant-scoped model, keyed by the reservation's real
        // `property_id` — same reason as timeline(): `Property::policies()` carries no generics, so
        // reaching the rows through the relation degrades them to bare Models.
        $policies = PropertyPolicy::query()
            ->where('property_id', $reservation->property_id)
            ->get();

        foreach ($policies as $row) {
            // Read through the Eloquent accessor: `cancellation` is a json column that PropertyPolicy
            // casts to `array`, but the static schema scanner sees only the raw json (string|null) and
            // does not apply the cast. getAttribute() applies the real cast at runtime and returns mixed,
            // so the guard below is a genuine check rather than a fight with the type. Same idiom as
            // FormatsOwnerData::portfolioCurrency() / OwnerExpenses::sourceType().
            $policy = $row->getAttribute('cancellation');

            if (! is_array($policy) || $policy === []) {
                continue;
            }

            $parts = [];

            $type = $policy['type'] ?? null;
            if (is_string($type) && trim($type) !== '') {
                // No policy-type vocabulary exists — title-case the stored value, never map it to an
                // invented enum. Same posture as sourceLabel()'s default arm.
                $parts[] = ucfirst(str_replace('_', ' ', trim($type)));
            }

            // array_key_exists, not isset/truthiness: `free_until_days: 0` is a real, meaningful value.
            if (array_key_exists('free_until_days', $policy) && is_numeric($policy['free_until_days'])) {
                $days = (int) $policy['free_until_days'];
                $parts[] = $days > 0
                    ? trans_choice('php/livewire/reservation_detail.free_until_days', $days, ['count' => $days])
                    : __('php/livewire/reservation_detail.free_until_arrival');
            }

            if ($parts === []) {
                continue;
            }

            return ['summary' => implode(' — ', $parts)];
        }

        return null;
    }

    /**
     * Assemble the append-only ledger + reconciled totals from the real folio rows.
     *
     * @return array<string, mixed>
     */
    private function buildFolio(Folio $folioModel, string $currency): array
    {
        /** @var list<array{ts: int, entry: array<string, mixed>}> $entries */
        $entries = [];

        foreach ($folioModel->items as $item) {
            $amount = (int) $item->amount_minor;
            $entries[] = [
                'ts' => CarbonImmutable::parse($item->posted_at ?? $item->created_at)->getTimestamp(),
                'entry' => [
                    'label' => $this->folioItemLabel((string) $item->type),
                    'desc' => $item->label(),
                    'date' => CarbonImmutable::parse($item->service_date ?? $item->posted_at ?? $item->created_at)->translatedFormat(LocalDate::pattern('j M')),
                    'amount' => ($amount < 0 ? '' : '+').$this->money($amount, $currency),
                    'tone' => $amount < 0 ? 'refund' : 'charge',
                    'flag' => null,
                    'refundable' => false,
                    'payment_id' => null,
                ],
            ];
        }

        foreach ($folioModel->payments as $payment) {
            $entries[] = ['ts' => CarbonImmutable::parse($payment->processed_at ?? $payment->created_at)->getTimestamp(), 'entry' => $this->paymentEntry($payment, $currency)];
        }

        usort($entries, fn (array $a, array $b): int => $a['ts'] <=> $b['ts']);

        // Reconciliation figures come from the SHARED FolioTotals formula (same one the folio PDF uses).
        $totals = FolioTotals::for($folioModel);
        $balanceMinor = $totals['balance_minor'];

        // Release 2 · A8 — the folio's card page that can still be paid (a desk payment link, or the guest's own page), to copy
        $openPage = app(FolioCardPage::class)->openPage($folioModel);

        return [
            'card_link' => $openPage === null ? null : [
                'url' => $openPage['url'],
                'amount' => $this->money($openPage['amount_minor'], $openPage['currency']),
                'expires' => $openPage['expires_at']->copy()->timezone((string) ($folioModel->reservation?->property?->timezone ?: 'UTC'))->translatedFormat(LocalDate::pattern('j M, H:i')),
            ],
            'ledger' => array_map(fn (array $e): array => $e['entry'], $entries),
            'charges' => $this->money($totals['charges_minor'], $currency),
            'paid' => $this->money($totals['paid_minor'], $currency),
            'balance' => $this->money($balanceMinor, $currency),
            'balance_minor' => $balanceMinor,
            'has_balance' => $balanceMinor > 0,
            // Cross-check against the folio's own cached figures — the presentation reconciles to the
            // cent with FolioService's ledger recompute (they are computed from the same rows).
            'reconciles' => $balanceMinor === (int) $folioModel->balance_minor,
        ];
    }

    /**
     * One payment → a ledger line. Payments negative; refunds their own positive offsetting line;
     * holds/pending/failed shown honestly with no balance effect.
     *
     * @return array<string, mixed>
     */
    private function paymentEntry(Payment $payment, string $currency): array
    {
        $amount = (int) $payment->amount_minor;
        $type = (string) $payment->type;
        $status = (string) $payment->status;
        $date = CarbonImmutable::parse($payment->processed_at ?? $payment->created_at)->translatedFormat(LocalDate::pattern('j M'));

        // Settled inbound money — reduces the balance. Refundable ONLY while un-refunded headroom remains:
        // `refundable => true` for any settled payment is what kept the button on screen after a full refund
        // and made the cumulative over-refund reachable (docs/DECISIONS.md 2026-07-16). The service is still
        // the authority — this just stops the UI inviting a rejection.
        if (in_array($type, ['payment', 'capture'], true) && in_array($status, ['succeeded', 'captured'], true)) {
            $remaining = app(FolioService::class)->remainingRefundableMinor($payment);

            // QA D2-OBS-1 — surface the REAL method (Cash / Bank transfer / Card) on the ledger line instead of a
            // bare "Received", so the folio distinguishes how the money came in.
            $methodLabel = $payment->methodLabel();

            return [
                'label' => $type === 'capture' ? __('php/livewire/reservation_detail.type_capture') : __('php/livewire/reservation_detail.type_payment'),
                'desc' => $methodLabel !== null ? __('php/livewire/reservation_detail.received_via', ['method' => $methodLabel]) : __('php/livewire/reservation_detail.received'),
                'date' => $date,
                'amount' => '−'.$this->money($amount, $currency),
                'tone' => 'paid',
                'flag' => $remaining > 0 && $remaining < $amount ? __('php/livewire/reservation_detail.partly_refunded') : null,
                'refundable' => $remaining > 0,
                'remaining_refundable_minor' => $remaining,
                'remaining_refundable' => $this->money($remaining, $currency),
                'payment_id' => $payment->id,
            ];
        }

        // Refund — its OWN offsetting line; the original payment line is untouched (correct-by-reversal).
        if ($type === 'refund' && $status === 'succeeded') {
            return ['label' => __('php/livewire/reservation_detail.type_refund'), 'desc' => __('php/livewire/reservation_detail.reverses_payment'), 'date' => $date, 'amount' => '+'.$this->money($amount, $currency), 'tone' => 'refund', 'flag' => null, 'refundable' => false, 'payment_id' => null];
        }

        // A hold that has been RELEASED (D-HOLD-STUCK, 2026-11-11): the guest's card was freed and nothing was charged. The hold's own payment row
        // stays as written (`authorized`) — the authorization carries the lifecycle — so it is read from there, or the line would say "Hold" for ever.
        if ($type === 'deposit_hold' && (string) $payment->authorization?->status === 'released') {
            return ['label' => __('php/livewire/reservation_detail.type_deposit_hold'), 'desc' => __('php/livewire/reservation_detail.hold_released_desc'), 'date' => $date, 'amount' => $this->money($amount, $currency), 'tone' => 'muted', 'flag' => __('php/livewire/reservation_detail.flag_released'), 'refundable' => false, 'payment_id' => null];
        }

        // A real deposit/pre-authorization hold (shown only because the row genuinely exists). Releasable only while its authorization is still
        // `authorized` — the button is offered for exactly that (the route is gated `payments.refund`; the view checks it too).
        if ($type === 'deposit_hold' && $status === 'authorized') {
            $open = $payment->authorization !== null && (string) $payment->authorization->status === 'authorized';

            return ['label' => __('php/livewire/reservation_detail.type_deposit_hold'), 'desc' => __('php/livewire/reservation_detail.pre_authorized'), 'date' => $date, 'amount' => $this->money($amount, $currency), 'tone' => 'hold', 'flag' => __('php/livewire/reservation_detail.flag_hold'), 'refundable' => false, 'payment_id' => null, 'release_authorization_id' => $open ? (string) $payment->authorization->id : null];
        }

        // Pending (3DS/processing) or failed/voided — real rows, no balance effect, flagged honestly.
        $flag = $this->paymentStatusFlag($status);

        return ['label' => $this->paymentTypeLabel($type), 'desc' => __('php/livewire/reservation_detail.not_counted'), 'date' => $date, 'amount' => $this->money($amount, $currency), 'tone' => 'muted', 'flag' => $flag, 'refundable' => false, 'payment_id' => null];
    }

    /** A reservation unit line's status, by its code (reservation_units.status); an unknown code reads as before. */
    private function unitStatusLabel(string $status): string
    {
        return match ($status) {
            'active' => __('php/livewire/reservation_detail.unit_status_active'),
            'cancelled' => __('php/livewire/reservation_detail.unit_status_cancelled'),
            'moved' => __('php/livewire/reservation_detail.unit_status_moved'),
            default => ucfirst($status),
        };
    }

    /** A not-counted payment line's label, by its type code (payments.type); an unknown code reads as before. */
    private function paymentTypeLabel(string $type): string
    {
        return match ($type) {
            'payment' => __('php/livewire/reservation_detail.type_payment'),
            'capture' => __('php/livewire/reservation_detail.type_capture'),
            'refund' => __('php/livewire/reservation_detail.type_refund'),
            'deposit_hold' => __('php/livewire/reservation_detail.type_deposit_hold'),
            'void' => __('php/livewire/reservation_detail.type_void'),
            'chargeback' => __('php/livewire/reservation_detail.type_chargeback'),
            default => ucfirst($type),
        };
    }

    /** A not-counted payment line's flag, by its status code (payments.status); an unknown code reads as before. */
    private function paymentStatusFlag(string $status): string
    {
        return match ($status) {
            'pending' => __('php/livewire/reservation_detail.flag_pending'),
            'succeeded' => __('php/livewire/reservation_detail.flag_succeeded'),
            'failed' => __('php/livewire/reservation_detail.flag_failed'),
            'refunded' => __('php/livewire/reservation_detail.flag_refunded'),
            'authorized' => __('php/livewire/reservation_detail.flag_authorized'),
            'captured' => __('php/livewire/reservation_detail.flag_captured'),
            'voided' => __('php/livewire/reservation_detail.flag_voided'),
            default => ucfirst($status),
        };
    }
}
