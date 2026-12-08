<?php

declare(strict_types=1);

namespace App\Services\Channex;

use App\Jobs\Sync\ProcessChannexWebhookJob;
use App\Models\Channel;
use App\Models\Property;
use App\Models\SyncJob;
use App\Models\WebhookEvent;
use App\Services\BookingImportService;
use App\Services\SyncJobDispatcher;
use App\Support\Events\AuditEventRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Release 2 · C — what Channex sends IN: bookings (as revisions), the property's OTA list, and the feed of revisions not yet
 * acknowledged. The one inventory path is untouched: a booking goes through {@see BookingImportService} (and from there
 * AssignmentService), exactly as before.
 *
 * ⚠️ ACKNOWLEDGE ONLY AFTER THE BOOKING IS SAFELY IN. Channex re-sends an unacknowledged revision (30 minutes, then emails), and from
 * 16 November it strips the guest's contact details from an ACKNOWLEDGED revision — so the guest is written first, the ack last. A
 * failure in between leaves it unacknowledged: the retry re-applies it (import / modify / cancel are idempotent) and acknowledges then.
 */
class ChannexInbound
{
    public function __construct(
        private ChannelManagerClient $client,
        private BookingImportService $importer,
        private SyncJobDispatcher $dispatcher,
        private AuditEventRecorder $audit,
    ) {}

    /** Fetch one revision, apply it, acknowledge it. Throws (→ retry, then dead letter on the Channels page) on any failure. */
    public function applyRevision(Channel $channel, string $revisionId): void
    {
        $revision = $this->client->bookingRevision($revisionId);

        if (($revision['property_id'] ?? null) !== null && (string) $revision['property_id'] !== (string) $channel->external_property_id) {
            throw new InvalidArgumentException('Channex booking revision belongs to another property.');
        }

        $currency = (string) (Property::query()->whereKey($channel->property_id)->value('currency') ?: 'EUR');
        $booking = ChannexBookingRevision::toBooking($revision, $currency);

        match (ChannexBookingRevision::status($revision)) {
            'new' => $this->importer->import($channel, $booking),
            'modified' => $this->importer->modify($channel, $booking),
            'cancelled' => $this->importer->cancel($channel, $booking),
        };

        $this->client->acknowledgeRevision((string) ($revision['id'] ?? $revisionId));

        $settings = $channel->settings ?? [];
        $settings['last_booking_at'] = Carbon::now()->toIso8601String();
        $channel->forceFill(['settings' => $settings])->save();
    }

    /**
     * THE SAFETY NET for a missed webhook: every revision Channex still holds unacknowledged for this property is recorded and
     * queued through the SAME path a webhook takes — keyed on the revision id, so a revision the webhook already brought is not
     * applied twice. Returns how many were newly queued.
     */
    public function pull(Channel $channel): int
    {
        if ($channel->external_property_id === null || $channel->external_property_id === '') {
            return 0;
        }

        $queued = 0;
        foreach ($this->client->bookingFeed((string) $channel->external_property_id) as $revision) {
            $revisionId = (string) ($revision['id'] ?? '');
            if ($revisionId === '') {
                continue;
            }
            $externalEventId = 'revision:'.mb_substr($revisionId, 0, 80);

            $event = WebhookEvent::createOrFirst(
                ['source' => 'channex', 'external_event_id' => $externalEventId],
                [
                    'channel_id' => $channel->getKey(),
                    'event_type' => 'booking_feed',
                    'signature_verified' => true,   // fetched FROM Channex with our key, not received
                    'payload' => ['event' => 'booking_feed', 'payload' => ['revision_id' => $revisionId, 'property_id' => (string) $channel->external_property_id]],
                    'status' => WebhookEvent::STATUS_RECEIVED,
                    'received_at' => now(),
                ],
            );

            if ($event->wasRecentlyCreated) {
                $this->dispatcher->dispatch(
                    type: 'booking_import',
                    direction: 'inbound',
                    idempotencyKey: "channex_webhook:{$channel->getKey()}:{$externalEventId}",
                    jobClass: ProcessChannexWebhookJob::class,
                    payloadSummary: ['webhook_event_id' => $event->getKey()],
                    channelId: (string) $channel->getKey(),
                );
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * "Try again" for a booking that could not be imported (its job went to the dead letter after every retry — Channex keeps the
     * revision unacknowledged, but a revision already recorded is never queued twice by the webhook or the pull). The same recorded
     * event is queued once more, through the same path. Returns false when there is nothing to retry (already imported, not a
     * dead-lettered booking job).
     */
    public function retry(SyncJob $deadLetter, ?string $actorId = null): bool
    {
        if ($deadLetter->type !== 'booking_import' || $deadLetter->status !== 'dead_letter') {
            return false;
        }
        $eventId = ($deadLetter->payload_summary ?? [])['webhook_event_id'] ?? null;
        $event = is_string($eventId) ? WebhookEvent::query()->find($eventId) : null;
        if ($event === null || $event->status === WebhookEvent::STATUS_PROCESSED) {
            return false;
        }

        $event->update(['status' => WebhookEvent::STATUS_RECEIVED, 'error' => null]);
        $retry = $this->dispatcher->dispatch(
            type: 'booking_import',
            direction: 'inbound',
            idempotencyKey: "channex_webhook:{$event->channel_id}:{$event->external_event_id}:retry:".Str::ulid(),
            jobClass: ProcessChannexWebhookJob::class,
            payloadSummary: ['webhook_event_id' => $event->getKey()],
            channelId: (string) $event->channel_id,
        );
        $channel = Channel::query()->find($event->channel_id);
        $this->audit->record('channel.booking_import_retried', $channel, null,
            ['failed_sync_job_id' => (string) $deadLetter->getKey(), 'retry_sync_job_id' => (string) $retry->getKey()],
            actorType: $actorId !== null ? 'user' : null, actorId: $actorId);

        return true;
    }

    /**
     * Read the property's OTAs (Booking.com, Airbnb …) from Channex and keep them on the channel row (`settings.otas`) — the
     * Channels page reads that, so opening the page never waits on Channex. Called after connecting, on Channex's channel events
     * and by the page's Refresh.
     */
    public function refreshOtas(Channel $channel): void
    {
        if ($channel->external_property_id === null || $channel->external_property_id === '') {
            return;
        }

        $otas = $this->client->listChannels((string) $channel->external_property_id);
        $settings = $channel->settings ?? [];
        $settings['otas'] = $otas;
        $settings['otas_read_at'] = Carbon::now()->toIso8601String();
        $channel->forceFill(['settings' => $settings])->save();
    }
}
