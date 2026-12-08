<?php

declare(strict_types=1);

namespace App\Support\Property;

use App\Models\Channel;
use App\Models\Group;
use App\Models\GuestChangeRequest;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceTicket;
use App\Models\MessageThread;
use App\Models\OverbookingConflict;
use App\Models\Property;
use App\Models\RateProposal;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\RoomType;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;

/**
 * WHAT A WRITE ON ANOTHER ROW MAY REACH — the person's property allow-list (#38, the `property_user` pivot-or-all rule),
 * applied to the records one operator page writes by ID.
 *
 * ⚠️⚠️ DEC-i / DEC-j / DEC-q (2026-11-11, his "do all"): the Portfolio's Edit, every maintenance write, every housekeeping write
 * and the rate-proposal writes found their row through the TENANT scope only. Staff limited to some properties could change another
 * property's records by posting an id — the same hole DEC-k closed for units and DEC-l for rates. A row on a property outside the
 * person's allow-list is NOT FOUND — a 404, never a 403 that would confirm it exists.
 *
 * ⚠️ WHY `accessibleIds()` AND NOT `readIds()` (the rule RateScope uses): `readIds()` is the property ON SCREEN, so it would 404 a
 * deep link or a bell notification to a property the person works in but has not selected. An id-addressed write needs only the
 * allow-list — exactly what the maintenance Edit and the Portfolio's Remove / Keep already asked.
 *
 * ⚠️ FAIL CLOSED: an empty allow-list (no property context, no property) finds NOTHING. These writers run only under `/app`,
 * where `SetCurrentPropertyForWebRequest` activates the context; a caller with no context gets a 404, never "everything".
 */
final class PropertyScope
{
    /** @return list<string> */
    private function ids(): array
    {
        return app(PropertyContext::class)->accessibleIds();
    }

    public function unit(string $id): Unit
    {
        return Unit::query()->whereIn('property_id', $this->ids())->findOrFail($id);
    }

    /** @return Builder<MaintenanceTicket> */
    public function tickets(): Builder
    {
        $ids = $this->ids();

        return MaintenanceTicket::query()->whereHas('unit', fn (Builder $u) => $u->whereIn('property_id', $ids));
    }

    /** @param  list<string>  $with */
    public function ticket(string $id, array $with = []): MaintenanceTicket
    {
        return $this->tickets()->with($with)->findOrFail($id);
    }

    /** @return Builder<HousekeepingTask> */
    public function tasks(): Builder
    {
        return HousekeepingTask::query()->whereIn('property_id', $this->ids());
    }

    public function task(string $id): HousekeepingTask
    {
        return $this->tasks()->findOrFail($id);
    }

    /**
     * ⚠️⚠️ VY-05 (2026-11-24, reproduced) — RESERVATIONS. Every reservation, folio and front-desk route found its booking through the
     * TENANT scope only: a Front Desk user assigned to one property opened another property's reservation, printed its folio and
     * checked its guest in. A booking on a property outside the person's allow-list is NOT FOUND, like every other row here.
     *
     * @return Builder<Reservation>
     */
    public function reservations(): Builder
    {
        return Reservation::query()->whereIn('property_id', $this->ids());
    }

    /** @param  list<string>  $with */
    public function reservation(string $id, array $with = []): Reservation
    {
        return $this->reservations()->with($with)->findOrFail($id);
    }

    /** A guest's change request is on a property through its reservation (VY-05). */
    public function changeRequest(string $id): GuestChangeRequest
    {
        $ids = $this->ids();

        return GuestChangeRequest::query()
            ->whereHas('reservation', fn (Builder $r) => $r->whereIn('property_id', $ids))
            ->findOrFail($id);
    }

    /**
     * ⚠️⚠️ D-VY05-NEIGHBOURS (found 2026-11-24 sweeping VY-05's own fix; fixed 2026-11-25) — the records that belong to a booking or its
     * guest were still found through the TENANT scope only: a person limited to some properties read another property's guest
     * conversations, reviews and group bookings. They now follow the same allow-list.
     *
     * Is this person limited to SOME of the organisation's properties? (Full access = the allow-list is every property — the
     * pivot-or-all rule, #38.) Fail closed: no context → an empty list → limited, to nothing.
     */
    public function limited(): bool
    {
        return count($this->ids()) < Property::query()->count();
    }

    /**
     * The Inbox's conversations this person may see. A thread has no property of its own, so it is reached through what it is about:
     *   · a guest thread linked to a booking → that booking's property;
     *   · a guest thread with no booking → a property where that guest has a booking;
     *   · an owner thread → a property where that owner has a unit.
     * ⚠️ FULL ACCESS SEES EVERY THREAD — including a guest who wrote before booking anything, whom no property would otherwise reach.
     *
     * @return Builder<MessageThread>
     */
    public function threads(): Builder
    {
        $query = MessageThread::query();
        if (! $this->limited()) {
            return $query;
        }
        $ids = $this->ids();

        return $query->where(function (Builder $q) use ($ids): void {
            $q->whereHas('reservation', fn (Builder $r) => $r->whereIn('property_id', $ids))
                ->orWhere(fn (Builder $g) => $g->whereNull('reservation_id')->whereNotNull('guest_id')
                    ->whereIn('guest_id', Reservation::query()->whereIn('property_id', $ids)->select('lead_guest_id')))
                ->orWhere(fn (Builder $o) => $o->whereNotNull('owner_id')
                    ->whereIn('owner_id', Unit::query()->whereIn('property_id', $ids)->whereNotNull('owner_id')->select('owner_id')));
        });
    }

    public function thread(string $id): MessageThread
    {
        return $this->threads()->findOrFail($id);
    }

    /**
     * Reviews on this person's properties — a review is on a property through its reservation.
     *
     * @return Builder<Review>
     */
    public function reviews(): Builder
    {
        if (! $this->limited()) {
            return Review::query();
        }
        $ids = $this->ids();

        return Review::query()->whereHas('reservation', fn (Builder $r) => $r->whereIn('property_id', $ids));
    }

    public function review(string $id): Review
    {
        return $this->reviews()->findOrFail($id);
    }

    /** A group booking is on its own property. */
    public function group(string $id): ?Group
    {
        return Group::query()->whereIn('property_id', $this->ids())->find($id);
    }

    public function roomType(string $id): RoomType
    {
        return RoomType::query()->whereIn('property_id', $this->ids())->findOrFail($id);
    }

    /** A rate proposal is on a property through its room type. */
    public function proposal(string $id): RateProposal
    {
        $ids = $this->ids();

        return RateProposal::query()
            ->whereHas('roomType', fn (Builder $r) => $r->whereIn('property_id', $ids))
            ->findOrFail($id);
    }

    /** VY-19 (Release 2 · C) — an overbooking conflict, on a property in the person's allow-list (404 otherwise). */
    public function overbookingConflict(string $id): OverbookingConflict
    {
        return OverbookingConflict::query()->whereIn('property_id', $this->ids())->findOrFail($id);
    }

    /** Release 2 · C — a property's channel connection, on a property in the person's allow-list (404 otherwise). */
    public function channel(string $id): Channel
    {
        return Channel::query()->whereIn('property_id', $this->ids())->findOrFail($id);
    }

    /** Release 2 · C — a property in the person's allow-list (404 otherwise). */
    public function property(string $id): Property
    {
        return Property::query()->whereIn('id', $this->ids())->findOrFail($id);
    }
}
