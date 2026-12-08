<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Services\Push\PushDevices;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Release 2 · B — one notification's push, to every device of one person, OFF the request ({@see WebPushChannel} queues it): a
 * push service that is slow or down must never slow a booking or a check-in. On production the queue is drained every minute.
 *
 * ⚠️ ONE TRY: a retry would push again to the devices that already got it. A device that failed keeps its failure on its row.
 */
final class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /**
     * @param  array{title: string, body: string, url: string, tag: string}  $payload
     */
    public function __construct(public readonly string $userId, public readonly array $payload) {}

    public function handle(PushDevices $devices): void
    {
        $user = User::query()->find($this->userId);
        if ($user !== null) {
            $devices->deliver($user, $this->payload);
        }
    }
}
