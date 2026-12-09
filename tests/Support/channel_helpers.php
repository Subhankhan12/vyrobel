<?php

use App\Models\Channel;
use App\Services\Channex\ChannelManagerClient;
use App\Services\Channex\FakeChannexClient;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Release 2 · C — the webhook token every test channel is given (only its hash is stored, as in production). */
const VY_CHANNEX_TEST_TOKEN = 'test-channex-webhook-token-0123456789abcdef';

if (! function_exists('fakeChannex')) {
    /** The in-memory Channex every test talks to (a container singleton — the same instance a queued job uses). */
    function fakeChannex(): FakeChannexClient
    {
        $client = app(ChannelManagerClient::class);
        expect($client)->toBeInstanceOf(FakeChannexClient::class);

        /** @var FakeChannexClient $client */
        return $client;
    }
}

if (! function_exists('channelScenario')) {
    /**
     * A seedScenario() plus one connected Channel on that property (no mapping yet), with the test webhook token.
     *
     * @return array{scenario: array<string, mixed>, channel: Channel}
     */
    function channelScenario(): array
    {
        $s = seedScenario(1);
        $channel = Channel::factory()->create([
            'property_id' => $s['property']->id,
            'name' => 'Channex Main',
            'external_property_id' => 'chx-prop-1',
            'webhook_token_hash' => hash('sha256', VY_CHANNEX_TEST_TOKEN),
        ]);

        return ['scenario' => $s, 'channel' => $channel];
    }
}

if (! function_exists('channexBookingPayload')) {
    /**
     * A booking in the IMPORT SERVICE's shape, wrapped as `{event, event_id, booking}` — the test's own description of "what the OTA
     * sent". {@see postChannexWebhook()} turns it into what Channex really does: a revision held by the fake Channex (fetched by the
     * job) and a notice posted to the webhook. `event`: booking | booking_modification | booking_cancellation; `event_id` becomes the
     * revision id. Override any top-level or booking key via $overrides / $top.
     *
     * @param  array<string, mixed>  $overrides  merged into the `booking` sub-array
     * @param  array<string, mixed>  $top  merged into the top level (event, event_id)
     * @return array<string, mixed>
     */
    function channexBookingPayload(array $overrides = [], array $top = []): array
    {
        $booking = array_merge([
            'ota_reservation_id' => 'OTA-'.Str::upper(Str::random(8)),
            'currency' => 'EUR',
            'total_minor' => 20000,
            'customer' => [
                'ota_guest_id' => 'g-'.Str::random(6),
                'first_name' => 'Jane',
                'last_name' => 'Doe',
                'email' => 'jane@example.com',
            ],
            'rooms' => [[
                'external_room_type_id' => 'chx-rt-1',
                'external_rate_plan_id' => 'chx-rp-1',
                'checkin_date' => '2026-09-01',
                'checkout_date' => '2026-09-03',
                'occupancy' => ['adults' => 2, 'children' => 0],
                'amount_minor' => 20000,
            ]],
        ], $overrides);

        return array_merge([
            'event' => 'booking',
            'event_id' => 'evt-'.Str::upper(Str::random(10)),
            'booking' => $booking,
        ], $top);
    }
}

/**
 * ⚠️ THE WORKER'S MEMORY CEILING, DEFINED ONCE — and it is a real bug fix, not tuning.
 *
 * `queue:work` defaults to `--memory=128` (MB) and checks it BEFORE taking a job: over the limit it stops
 * immediately and **silently**, having processed nothing. In a test that is indistinguishable from "the job
 * ran and did nothing" — the webhook returns 202, the worker exits, and the assertions report zero imported
 * reservations as though the import path were broken.
 *
 * ⚠️ THIS IS WHY BookingImportTest PASSED ALONE AND FAILED IN THE FULL SUITE, and it is NOT leaked state:
 * measured at this exact call, the process holds ~121 MB partway through the suite (still under the limit,
 * still green) and **165–169 MB in a full run** — over it. Nothing a prior test wrote mattered; what changed
 * was the ambient memory of the PHP process, which is why no preceding test could ever reproduce it.
 *
 * Tied to phpunit.xml's own `memory_limit=512M`, so the worker never self-terminates before PHP itself
 * would — a genuine runaway is still stopped, an ordinary long suite no longer silently eats jobs.
 */
const VY_QUEUE_WORKER_MEMORY_MB = 512;

if (! function_exists('drainSync')) {
    /**
     * Process the `sync` queue on the `database` connection until empty — drains a webhook-import
     * job plus any ARI-push job it enqueues. Use in happy-path tests; failure/retry tests drive
     * `queue:work --once` manually so backoff/dead-letter timing is explicit.
     */
    function drainSync(): void
    {
        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'sync',
            '--stop-when-empty' => true,
            '--memory' => vyQueueWorkerMemoryMb(),
        ]);
    }
}

if (! function_exists('vyQueueWorkerMemoryMb')) {
    /**
     * ⚠️ PHP'S LIMIT AS IT IS NOW, never below the constant. `lang:check` and `lang:todo` raise `memory_limit` to 1G for the
     *    rest of the process, so a fixed 512 sat BELOW PHP's real limit late in a full run: 🔬 2026-12-09, Vy19's two webhook
     *    tests failed only in the full suite — the worker ran ONE job (the ARI push), saw 565 MB ≥ 512 and stopped, leaving
     *    the booking import `pending` with 0 attempts. Same trap as above, a new way in.
     */
    function vyQueueWorkerMemoryMb(): int
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') {
            return 1 << 20;   // no PHP limit: no worker limit either
        }
        $mb = match (strtolower(substr($limit, -1))) {
            'g' => (int) $limit * 1024,
            'm' => (int) $limit,
            'k' => intdiv((int) $limit, 1024),
            default => intdiv((int) $limit, 1048576),
        };

        return max(VY_QUEUE_WORKER_MEMORY_MB, $mb);
    }
}

if (! function_exists('channexRevisionFromBooking')) {
    /**
     * The import shape → a Channex booking revision's attributes (docs.channex.io: booking-revisions), as the fake hands it back.
     *
     * @param  array<string, mixed>  $booking
     * @return array<string, mixed>
     */
    function channexRevisionFromBooking(string $revisionId, array $booking, string $status, string $externalPropertyId): array
    {
        $money = fn (int $minor): string => intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
        $customer = is_array($booking['customer'] ?? null) ? $booking['customer'] : [];
        $revision = [
            'id' => $revisionId,
            'booking_id' => (string) $booking['ota_reservation_id'],
            'property_id' => $externalPropertyId,
            'status' => $status,
            'currency' => $booking['currency'] ?? 'EUR',
            'amount' => $money((int) ($booking['total_minor'] ?? 0)),
            'customer' => array_filter([
                'name' => $customer['first_name'] ?? null,
                'surname' => $customer['last_name'] ?? null,
                'mail' => $customer['email'] ?? null,
                'phone' => $customer['phone'] ?? null,
            ], fn ($v) => $v !== null),
            'rooms' => array_map(fn (array $room): array => [
                'room_type_id' => $room['external_room_type_id'] ?? null,
                'rate_plan_id' => $room['external_rate_plan_id'] ?? null,
                'checkin_date' => $room['checkin_date'] ?? null,
                'checkout_date' => $room['checkout_date'] ?? null,
                'amount' => $money((int) ($room['amount_minor'] ?? 0)),
                'occupancy' => $room['occupancy'] ?? ['adults' => 1, 'children' => 0],
            ], is_array($booking['rooms'] ?? null) ? $booking['rooms'] : []),
        ];
        foreach (['ota_name', 'ota_reservation_code', 'ota_commission'] as $optional) {
            if (isset($booking[$optional])) {
                $revision[$optional] = $booking[$optional];
            }
        }

        return $revision;
    }
}

if (! function_exists('postChannexWebhook')) {
    /**
     * POST a Channex webhook to a channel's endpoint the way Channex does (Release 2 · C): a booking payload from
     * {@see channexBookingPayload()} is first held by the fake Channex as a revision (the job FETCHES it), then the real notice
     * `{event, payload: {booking_id, property_id, revision_id}, property_id, …}` is posted with the channel's token header. Any other
     * payload is posted as given. `$validToken = false` sends a wrong token (the rejection test).
     *
     * @param  array<string, mixed>  $payload
     */
    function postChannexWebhook(Channel $channel, array $payload, bool $validToken = true): TestResponse
    {
        if ($channel->exists && $channel->webhook_token_hash === null) {
            $channel->forceFill(['webhook_token_hash' => hash('sha256', VY_CHANNEX_TEST_TOKEN)])->saveQuietly();
        }

        $body = $payload;
        if (is_array($payload['booking'] ?? null)) {
            $revisionId = (string) ($payload['event_id'] ?? 'rev-'.Str::random(10));
            [$event, $status] = match ($payload['event'] ?? 'booking') {
                'booking_modification' => ['booking_modification', 'modified'],
                'booking_cancellation' => ['booking_cancellation', 'cancelled'],
                default => ['booking_new', 'new'],
            };
            $externalPropertyId = (string) $channel->external_property_id;
            fakeChannex()->revisions[$revisionId] = channexRevisionFromBooking($revisionId, $payload['booking'], $status, $externalPropertyId);
            $body = [
                'event' => $event,
                'payload' => [
                    'booking_id' => (string) $payload['booking']['ota_reservation_id'],
                    'property_id' => $externalPropertyId,
                    'revision_id' => $revisionId,
                ],
                'property_id' => $externalPropertyId,
                'user_id' => 'chx-user-1',
                'timestamp' => now()->toIso8601String(),
            ];
        }

        return test()->call(
            'POST',
            "/webhooks/channex/{$channel->id}",
            [],
            [],
            [],
            [
                'HTTP_'.str_replace('-', '_', strtoupper(Channel::WEBHOOK_TOKEN_HEADER)) => $validToken ? VY_CHANNEX_TEST_TOKEN : 'not-the-token',
                'CONTENT_TYPE' => 'application/json',
            ],
            json_encode($body, JSON_THROW_ON_ERROR),
        );
    }
}
