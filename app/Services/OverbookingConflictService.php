<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Availability;
use App\Models\OverbookingConflict;
use App\Models\ReservationUnit;
use App\Models\Unit;
use App\Support\Events\AuditEventRecorder;
use App\Support\Events\DomainEventRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * VY-19 (Release 2 · C) — the OPEN overbooking conflicts and the two ways to close one. A conflict is a channel booking that arrived
 * with no room free ({@see AssignmentService::importBooking()} keeps it, never drops it — F-52). Stored since Step 4, shown nowhere,
 * closable only by cancelling the booking. Now:
 *
 *   · SEAT it — in a free unit of the property ({@see AssignmentService::seatOverbookedLine()}, the inventory path, both checks);
 *   · SETTLE it — mark it handled outside Vyrobel (the guest was moved to another property, or the channel cancelled it). Nothing in
 *     the inventory moves: the line stays `overbooked` and uncounted, the conflict is closed with what happened and who said so.
 *
 * ⚠️ No free-text note is taken. `overbooking_conflicts.resolution_notes` exists, but a note about a guest is their PII and would have
 * to join the erasure path (CLAUDE.md, PII); the resolution CODE says what happened without one.
 */
class OverbookingConflictService
{
    /** What a person may record when the conflict was handled outside Vyrobel (the table's own enum, minus the seat outcomes). */
    public const SETTLEMENTS = ['moved', 'cancelled_external', 'other'];

    public function __construct(
        private AssignmentService $assignment,
        private AuditEventRecorder $audit,
        private DomainEventRecorder $domainEvents,
    ) {}

    /** @return Collection<int, OverbookingConflict> the tenant's open conflicts, the soonest arrival first */
    public function open(?string $propertyId = null): Collection
    {
        return OverbookingConflict::query()
            ->where('status', OverbookingConflict::STATUS_OPEN)
            ->when($propertyId !== null, fn ($q) => $q->where('property_id', $propertyId))
            ->orderBy('check_in')
            ->orderBy('detected_at')
            ->get();
    }

    /**
     * The units a conflict could be seated in: bookable units of the property, free for the stay's nights (no overlapping active line),
     * on a room type with a free count every night. Read-only — the seat itself re-checks both under the lock.
     *
     * @return Collection<int, Unit>
     */
    public function seatableUnits(OverbookingConflict $conflict): Collection
    {
        $in = CarbonImmutable::parse($conflict->check_in)->toDateString();
        $out = CarbonImmutable::parse($conflict->check_out)->toDateString();

        $busy = ReservationUnit::query()
            ->where('status', 'active')
            ->whereNotNull('unit_id')
            ->where('check_in', '<', $out)
            ->where('check_out', '>', $in)
            ->pluck('unit_id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        return Unit::query()
            ->where('property_id', $conflict->property_id)
            ->whereNotIn('id', $busy)
            ->orderBy('code')
            ->get()
            ->filter(fn (Unit $u): bool => $u->isBookable() && $this->roomTypeHasRoom((string) $u->room_type_id, $in, $out))
            ->values();
    }

    public function seat(OverbookingConflict $conflict, string $unitId, ?string $actorId): void
    {
        $this->assertOpen($conflict);
        $line = ReservationUnit::query()->findOrFail($conflict->reservation_unit_id);
        $this->assignment->seatOverbookedLine($line, $unitId, $actorId);
    }

    public function settle(OverbookingConflict $conflict, string $resolution, ?string $actorId): void
    {
        $this->assertOpen($conflict);
        if (! in_array($resolution, self::SETTLEMENTS, true)) {
            throw new InvalidArgumentException('Not a settlement: '.$resolution);
        }

        $conflict->forceFill([
            'status' => OverbookingConflict::STATUS_RESOLVED,
            'resolution' => $resolution,
            'resolved_by' => $actorId,
            'resolved_at' => now(),
        ])->save();

        $this->domainEvents->record('overbooking_conflict.settled', $conflict, ['resolution' => $resolution]);
        $this->audit->record('overbooking_conflict.settled', $conflict, ['status' => OverbookingConflict::STATUS_OPEN],
            ['status' => OverbookingConflict::STATUS_RESOLVED, 'resolution' => $resolution],
            actorType: $actorId !== null ? 'user' : null, actorId: $actorId);
    }

    private function assertOpen(OverbookingConflict $conflict): void
    {
        if ($conflict->status !== OverbookingConflict::STATUS_OPEN) {
            throw new InvalidArgumentException('This conflict is already closed.');
        }
    }

    private function roomTypeHasRoom(string $roomTypeId, string $in, string $out): bool
    {
        $nights = (int) CarbonImmutable::parse($in)->diffInDays(CarbonImmutable::parse($out));
        $rows = Availability::query()
            ->where('room_type_id', $roomTypeId)
            ->where('date', '>=', $in)
            ->where('date', '<', $out)
            ->get();

        return $rows->count() === $nights && $rows->every(fn (Availability $r): bool => $r->available() > 0);
    }
}
