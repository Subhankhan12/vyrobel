<?php

declare(strict_types=1);

namespace App\Jobs\Sync;

use App\Models\Channel;
use App\Models\SyncJob;
use App\Models\WebhookEvent;
use App\Services\ChannelConnectionService;
use App\Services\Channex\ChannexInbound;
use Throwable;

/**
 * Processes one recorded inbound Channex event through the Step 1 reliability backbone (retry/backoff/dead-letter). Reads the
 * `webhook_events` row referenced by the sync job, routes it by Channex's event name, and tracks the row's own status.
 *
 * Release 2 · C — Channex's real events (docs.channex.io, webhook-collection):
 *   · a BOOKING event (or a revision found by the feed pull) → fetch the revision, import / modify / cancel it, acknowledge it
 *     ({@see ChannexInbound::applyRevision()});
 *   · `non_acked_booking` with no revision → pull the property's feed;
 *   · a CHANNEL event (an OTA added, changed, switched on or off, disconnected) → re-read the property's OTA list;
 *   · `sync_error` / `rate_error` → the channel is flagged and the staff told (the push keeps running for the other OTAs);
 *   · anything else (Channex's test delivery, an event not subscribed) → recorded and done, never an error: a throw would retry a
 *     delivery that has nothing wrong with it into the dead letter.
 */
class ProcessChannexWebhookJob extends RetryableSyncJob
{
    private const BOOKING_EVENTS = ['booking', 'booking_new', 'booking_modification', 'booking_cancellation', 'non_acked_booking', 'booking_feed'];

    private const CHANNEL_EVENTS = ['new_channel', 'updated_channel', 'activate_channel', 'deactivate_channel', 'disconnect_channel', 'disconnect_listing'];

    private const PROBLEM_EVENTS = ['sync_error', 'rate_error'];

    protected function process(SyncJob $syncJob): void
    {
        /** @var array{webhook_event_id: string} $payload */
        $payload = $syncJob->payload_summary ?? [];

        $webhookEvent = WebhookEvent::query()->findOrFail($payload['webhook_event_id']);

        if ($webhookEvent->status === WebhookEvent::STATUS_PROCESSED) {
            return; // already applied by an earlier delivery — idempotent no-op
        }

        $webhookEvent->update(['status' => WebhookEvent::STATUS_PROCESSING]);

        try {
            $this->route($webhookEvent);

            $webhookEvent->update([
                'status' => WebhookEvent::STATUS_PROCESSED,
                'processed_at' => now(),
                'error' => null,
            ]);
        } catch (Throwable $e) {
            $webhookEvent->update([
                'status' => WebhookEvent::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            throw $e; // surface via the backbone (retry → dead-letter with a readable log)
        }
    }

    private function route(WebhookEvent $webhookEvent): void
    {
        $channel = Channel::query()->findOrFail($webhookEvent->channel_id);
        $inbound = app(ChannexInbound::class);

        /** @var array<string, mixed> $body */
        $body = $webhookEvent->payload ?? [];
        $data = is_array($body['payload'] ?? null) ? $body['payload'] : [];
        $revisionId = is_string($data['revision_id'] ?? null) && $data['revision_id'] !== '' ? $data['revision_id'] : null;
        $event = (string) $webhookEvent->event_type;

        match (true) {
            in_array($event, self::BOOKING_EVENTS, true) && $revisionId !== null => $inbound->applyRevision($channel, $revisionId),
            in_array($event, self::BOOKING_EVENTS, true) => $inbound->pull($channel),
            in_array($event, self::CHANNEL_EVENTS, true) => $inbound->refreshOtas($channel),
            in_array($event, self::PROBLEM_EVENTS, true) => app(ChannelConnectionService::class)->reportProblem($channel, 'Channex reported '.$event),
            default => null,
        };
    }
}
