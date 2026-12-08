<?php

declare(strict_types=1);

namespace App\Notifications\Operator;

use App\Models\Reservation;
use App\Notifications\FeedNotification;
use App\Services\AssignmentService;
use App\Support\Notifications\FeedParams;
use Illuminate\Support\Carbon;

/**
 * VY-19 (Release 2 · C) — a channel sold a stay there is no room for. {@see AssignmentService::importBooking()} keeps
 * such a line as `overbooked` and opens an `overbooking_conflicts` row (the guest's booking is real whatever we do — F-52); until
 * now nobody was told. Front desk: someone has to find a room, move the guest, or settle it with the channel before they arrive.
 * Name-only (#28): the reference and the dates, never the guest's contact details. Links to the conflict list on Channels.
 */
class OverbookingConflictNotification extends FeedNotification
{
    public function __construct(private Reservation $reservation, private int $rooms) {}

    public function eventKey(): string
    {
        return 'overbooking_conflict';
    }

    public function category(): string
    {
        return 'front_desk';
    }

    public function data(object $notifiable): array
    {
        $checkIn = FeedParams::date(Carbon::parse($this->reservation->check_in), 'j M');
        $checkOut = FeedParams::date(Carbon::parse($this->reservation->check_out), 'j M');
        $channel = is_string($this->reservation->ota_name) && $this->reservation->ota_name !== ''
            ? $this->reservation->ota_name
            : FeedParams::source((string) $this->reservation->source);

        return [
            'title' => $this->t('title', 'php/notifications/operator/overbooking_conflict_notification.title', ['reference' => (string) $this->reservation->reference]),
            'context' => $this->tc('context', 'php/notifications/operator/overbooking_conflict_notification.context', $this->rooms, ['channel' => $channel, 'check_in' => $checkIn, 'check_out' => $checkOut]),
            'url' => route('app.channels', [], false).'#vy-conflicts',
            'category' => 'front_desk',
        ];
    }
}
