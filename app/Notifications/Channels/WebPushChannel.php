<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Notifications\FeedNotification;
use Illuminate\Notifications\Notification;

/**
 * Release 2 · B — the PUSH channel of every {@see FeedNotification}. It is only ever reached when {@see FeedNotification::via()}
 * allowed it (push set up, the event pushes for this person, they have a device, not in their quiet hours), so all it does is build
 * the payload — here, in the recipient's language, as Laravel sends each notification — and queue the send, after the surrounding
 * transaction commits (a rolled-back booking must not push).
 */
final class WebPushChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notification instanceof FeedNotification) {
            return;
        }

        SendPushNotification::dispatch((string) $notifiable->getKey(), $notification->toWebPush($notifiable))->afterCommit();
    }
}
