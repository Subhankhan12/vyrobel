<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\PushSubscription;

/**
 * Release 2 · B — the {@see PushSender} tests bind: records each send (device id + the payload as sent) and answers what the test
 * set up for that device's endpoint — success by default; `answer[endpoint]` = a {@see PushSendResult} to return instead.
 * Never touches a network.
 */
final class FakePushSender implements PushSender
{
    /** @var list<array{device: string, payload: array<string, mixed>}> */
    public array $sent = [];

    /** @var array<string, PushSendResult> */
    public array $answer = [];

    public function send(PushSubscription $device, string $payload): PushSendResult
    {
        $this->sent[] = ['device' => $device->id, 'payload' => (array) json_decode($payload, true)];

        return $this->answer[$device->endpoint] ?? new PushSendResult(true);
    }
}
