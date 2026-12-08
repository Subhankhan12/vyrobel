<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\DomainEventRecorded;
use App\Jobs\Sync\AriPushJob;
use App\Models\Channel;
use App\Models\DomainEvent;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\SyncJob;
use App\Services\SyncJobDispatcher;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Enqueues an outbound ARI push (Step 3) whenever a domain event changes the sellable picture
 * for a room_type + date range: booking/cancel/no-show/extend (via AssignmentService),
 * inventory_block changes, and rate/restriction edits (via RateAndRestrictionService).
 *
 * A PURE consumer, same one-directional discipline as
 * {@see RecomputeAvailabilityOnInventoryChange}: it only ENQUEUES a job (via the Step 1
 * backbone) — it never mutates availability, never touches `sold`, and never emits domain
 * events itself (which would risk a push -> event -> push loop). Runs synchronously (no queue)
 * as a listener; the actual Channex call happens later, in the queued {@see AriPushJob}.
 *
 * Registered AFTER RecomputeAvailabilityOnInventoryChange for the same event (AppServiceProvider)
 * so inventory-structure changes (blocked/out_of_order) are already recomputed before this reads
 * `availability` — the push must reflect post-recompute state.
 */
class EnqueueAriPushOnInventoryChange
{
    /**
     * Event types whose payload already carries {room_type_id, start_date, end_date} — the same
     * shape RecomputeAvailabilityOnInventoryChange reads.
     */
    private const RANGE_PAYLOAD_TRIGGERS = [
        'inventory_block.created',
        'inventory_block.released',
        'unit.condition_changed',
        'unit.activated',
        'unit.deactivated',
        'rate_calendar.updated',
        'restriction.updated',
        // VY-19 (Release 2 · C) — a unit paused or resumed (owner or operator, one or many: OwnerUnitStatusService). Before these,
        // a pause wrote no domain event at all, so a paused unit stayed on sale on every channel.
        'unit.paused',
        'unit.resumed',
    ];

    /**
     * VY-19 (Release 2 · C) — a whole property's bookings paused or resumed (PropertyBookingPauseService): every room type of the
     * property (the event's subject) over the payload's {start_date, end_date}.
     */
    private const PROPERTY_TRIGGERS = [
        'property.bookings_paused',
        'property.bookings_resumed',
    ];

    /** Reservation-lifecycle events — affected room_type(s)+range derived from the subject. */
    private const RESERVATION_TRIGGERS = [
        'reservation.confirmed',
        'reservation.cancelled',
        'reservation.no_show',
        'reservation.imported',  // Step 4 OTA import — closes the loop: an OTA booking pushes ARI
        'reservation.modified',  // Step 4 OTA modification (re-synced lines)
    ];

    /** Single-line events — affected room_type+range derived from the reservation_unit itself. */
    private const RESERVATION_UNIT_TRIGGERS = [
        'reservation_unit.extended',
        'reservation_unit.cancelled',
        // VY-19 (Release 2 · C) — a stay moved to other dates frees the OLD nights and takes the NEW ones. It queued no push at
        // all, so the channels kept selling the new nights and refusing the old. The old range is in the payload's `from`.
        'reservation_unit.rescheduled',
        // VY-19 (Release 2 · C) — a channel booking that had no room is SEATED in a unit (AssignmentService::seatOverbookedLine):
        // the line now counts on its (possibly new) room type's nights, which the channels must stop selling.
        'reservation_unit.seated',
    ];

    public function __construct(
        private SyncJobDispatcher $dispatcher,
        private TenantContext $tenant,
    ) {}

    public function handle(DomainEventRecorded $event): void
    {
        $domainEvent = $event->domainEvent;
        $eventType = $domainEvent->event_type;

        $allTriggers = [...self::RANGE_PAYLOAD_TRIGGERS, ...self::PROPERTY_TRIGGERS, ...self::RESERVATION_TRIGGERS, ...self::RESERVATION_UNIT_TRIGGERS];
        if (! in_array($eventType, $allTriggers, true)) {
            return;
        }

        $this->tenant->forOrganization((string) $domainEvent->organization_id, function () use ($domainEvent, $eventType): void {
            // The early return above already restricts $eventType to the union of all three
            // trigger sets, so ruling out the first two guarantees the third — no need to
            // re-check it explicitly (and PHPStan can prove that).
            $ranges = match (true) {
                in_array($eventType, self::RANGE_PAYLOAD_TRIGGERS, true) => $this->rangesFromPayload($domainEvent->payload ?? []),
                in_array($eventType, self::PROPERTY_TRIGGERS, true) => $this->rangesFromProperty($domainEvent),
                in_array($eventType, self::RESERVATION_TRIGGERS, true) => $this->rangesFromReservation($domainEvent),
                default => $this->rangesFromReservationUnit($domainEvent),
            };

            foreach ($ranges as $range) {
                $this->enqueueForRoomType($range['room_type_id'], $range['start_date'], $range['end_date'], (string) $domainEvent->id);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{room_type_id: string, start_date: string, end_date: string}>
     */
    private function rangesFromPayload(array $payload): array
    {
        $roomTypeId = $payload['room_type_id'] ?? null;
        $start = $payload['start_date'] ?? null;
        $end = $payload['end_date'] ?? null;

        if (! is_string($roomTypeId) || ! is_string($start) || ! is_string($end)) {
            return [];
        }

        return [['room_type_id' => $roomTypeId, 'start_date' => $start, 'end_date' => $end]];
    }

    /**
     * Every room type of the property (the event's subject), over the payload's range.
     *
     * @return list<array{room_type_id: string, start_date: string, end_date: string}>
     */
    private function rangesFromProperty(DomainEvent $domainEvent): array
    {
        $payload = $domainEvent->payload ?? [];
        $start = $payload['start_date'] ?? null;
        $end = $payload['end_date'] ?? null;
        if (! is_string($start) || ! is_string($end) || ! is_string($domainEvent->subject_id)) {
            return [];
        }

        return RoomType::query()
            ->where('property_id', $domainEvent->subject_id)
            ->pluck('id')
            ->map(fn ($id): array => ['room_type_id' => (string) $id, 'start_date' => $start, 'end_date' => $end])
            ->values()
            ->all();
    }

    /**
     * A reservation may span multiple room_types (multi-room booking) — one range per distinct
     * room_type. We use ALL of the reservation's lines regardless of status: the push only needs
     * the affected room_type + date span, and each AriPushJob reads CURRENT availability at
     * execution time anyway. Using every line correctly covers confirm (active), cancel
     * (now-cancelled lines still tell us the freed dates), import (active + overbooked), and
     * modify (old cancelled dates ∪ new dates) — one robust path, no per-event status guessing.
     *
     * @return list<array{room_type_id: string, start_date: string, end_date: string}>
     */
    private function rangesFromReservation(DomainEvent $domainEvent): array
    {
        $reservation = Reservation::query()->find($domainEvent->subject_id);
        if ($reservation === null) {
            return [];
        }

        return $this->mergeByRoomType($reservation->reservationUnits()->get());
    }

    /**
     * @return list<array{room_type_id: string, start_date: string, end_date: string}>
     */
    private function rangesFromReservationUnit(DomainEvent $domainEvent): array
    {
        $reservationUnit = ReservationUnit::query()->find($domainEvent->subject_id);
        if ($reservationUnit === null) {
            return [];
        }

        $ranges = $this->mergeByRoomType(collect([$reservationUnit]));

        // A reschedule: one push over the old AND the new nights. ONE range per room type, not two — the idempotency key is
        // (channel, room type, event), so a second range for the same event would be swallowed by the first.
        $from = ($domainEvent->payload ?? [])['from'] ?? null;
        if ($domainEvent->event_type === 'reservation_unit.rescheduled' && is_array($from)
            && is_string($from['check_in'] ?? null) && is_string($from['check_out'] ?? null) && $ranges !== []) {
            $ranges[0]['start_date'] = min($ranges[0]['start_date'], CarbonImmutable::parse($from['check_in'])->toDateString());
            $ranges[0]['end_date'] = max($ranges[0]['end_date'], CarbonImmutable::parse($from['check_out'])->toDateString());
        }

        return $ranges;
    }

    /**
     * @param  Collection<int, ReservationUnit>  $lines
     * @return list<array{room_type_id: string, start_date: string, end_date: string}>
     */
    private function mergeByRoomType(Collection $lines): array
    {
        return $lines
            ->groupBy('room_type_id')
            ->map(fn (Collection $group, string $roomTypeId): array => [
                'room_type_id' => $roomTypeId,
                'start_date' => CarbonImmutable::parse($group->min('check_in'))->toDateString(),
                'end_date' => CarbonImmutable::parse($group->max('check_out'))->toDateString(),
            ])
            ->values()
            ->all();
    }

    /**
     * One push per channel connected to this room_type's property. Idempotency key is
     * (channel, room_type, triggering domain_event) — see docs/DECISIONS.md for why: it dedupes
     * a truly-redelivered event without collapsing two DIFFERENT events (e.g. book then cancel)
     * into one lost push, because each AriPushJob reads CURRENT state at process() time rather
     * than a snapshot captured at enqueue time — so re-ordering between two pushes for the same
     * room_type+range is harmless (the later read always reflects the true current state).
     */
    private function enqueueForRoomType(string $roomTypeId, string $startDate, string $endDate, string $domainEventId): void
    {
        $roomType = RoomType::query()->find($roomTypeId);
        if ($roomType === null) {
            return;
        }

        // Only channels the property has actually connected — pushing to a disconnected/
        // disabled channel would just be a guaranteed, wasted retry-to-dead-letter cycle.
        $channels = Channel::query()
            ->where('property_id', $roomType->property_id)
            ->where('status', 'connected')
            ->get();

        foreach ($channels as $channel) {
            if ($this->widenWaitingPush((string) $channel->id, $roomTypeId, $startDate, $endDate)) {
                continue;
            }

            $this->dispatcher->dispatch(
                type: 'ari_push',
                direction: 'outbound',
                idempotencyKey: "ari_push:{$channel->id}:{$roomTypeId}:{$domainEventId}",
                jobClass: AriPushJob::class,
                payloadSummary: [
                    'channel_id' => $channel->id,
                    'room_type_id' => $roomTypeId,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ],
                channelId: $channel->id,
            );
        }
    }

    /**
     * ⚠️ RELEASE 2 · C — ONE WAITING PUSH PER CHANNEL AND ROOM TYPE. Channex takes 10 ARI calls a minute per property, and a push
     * that keeps failing gives up after five tries (~9 minutes, {@see RetryableSyncJob::backoff()}) — so a burst of changes (a
     * bulk pause, a busy morning of bookings) queued one push each and the ones past the limit could be LOST, leaving a channel
     * selling rooms Vyrobel no longer has. A push that has not started yet reads the CURRENT state when it runs, so a second change
     * for the same channel and room type only needs that push's range WIDENED to cover it.
     *
     * Only a `pending` push is widened. The row is locked, and the worker claims a push with an UPDATE that waits on that lock and
     * reads the range after claiming it — so the widened range is the one it sends. A push already running (or failed and waiting
     * to retry) is left alone and a new one is queued, as before.
     */
    private function widenWaitingPush(string $channelId, string $roomTypeId, string $startDate, string $endDate): bool
    {
        return DB::transaction(function () use ($channelId, $roomTypeId, $startDate, $endDate): bool {
            $waiting = SyncJob::query()
                ->where('channel_id', $channelId)
                ->where('type', 'ari_push')
                ->where('status', 'pending')
                ->where('attempts', 0)
                ->where('payload_summary->room_type_id', $roomTypeId)
                ->orderBy('created_at')
                ->lockForUpdate()
                ->first();

            if ($waiting === null) {
                return false;
            }

            $payload = $waiting->payload_summary ?? [];
            $payload['start_date'] = min((string) ($payload['start_date'] ?? $startDate), $startDate);
            $payload['end_date'] = max((string) ($payload['end_date'] ?? $endDate), $endDate);
            $waiting->update(['payload_summary' => $payload]);

            return true;
        });
    }
}
