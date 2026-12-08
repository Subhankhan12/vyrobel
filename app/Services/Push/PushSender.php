<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\PushSubscription;

/**
 * Release 2 · B — sends one encrypted push to one device. {@see WebPushSender} is the real one (signed with the site's VAPID keys,
 * through the browser's push service); tests bind {@see FakePushSender}, which records what it was asked and never touches a network.
 */
interface PushSender
{
    public function send(PushSubscription $device, string $payload): PushSendResult;
}
