<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\Sync\ProcessChannexWebhookJob;
use App\Models\Channel;
use App\Models\WebhookEvent;
use App\Services\SyncJobDispatcher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public (unauthenticated) inbound Channex webhook. Does the MINIMUM in the request: resolve the channel → check the token → dedupe
 * (webhook_events) → enqueue → return fast. NO inventory work here; the booking is fetched and imported later in
 * {@see ProcessChannexWebhookJob}.
 *
 * Release 2 · C — CHANNEX'S REAL FORMAT (docs.channex.io, read 2026-12-09). Channex POSTs
 *   {"event": "booking_new", "payload": {"booking_id", "property_id", "revision_id"}, "property_id", "user_id", "timestamp"}
 * and the booking itself is FETCHED afterwards (GET /booking_revisions/{revision_id}) and acknowledged — a webhook body is a
 * notification, never trusted as the booking. The earlier version read a guessed `event_id` / `booking` body signed with a guessed
 * HMAC header; neither exists in Channex's format.
 *
 * AUTH: the per-channel token Vyrobel handed Channex when it registered this property's webhook, sent back by Channex as the
 * {@see Channel::WEBHOOK_TOKEN_HEADER} header on every delivery; only its hash is stored. No webhook registered → refused.
 *
 * DEDUPE: a booking event is keyed on its REVISION id (the same revision delivered twice, or by the webhook and the feed pull, is one
 * event); anything else on the body's hash.
 *
 * Runs outside any tenant context. Resolves the channel under an explicit super-admin context, then sets the tenant context to that
 * channel's org for the tenant-scoped writes. CSRF-exempt (bootstrap/app.php); no route-model binding (it would trip the tenant scope
 * before the context is set).
 */
class ChannexWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $channel,
        TenantContext $tenant,
        SyncJobDispatcher $dispatcher,
    ): JsonResponse {
        $channelModel = $tenant->runAsSuperAdmin(fn () => Channel::query()->find($channel));

        if ($channelModel === null) {
            return response()->json(['error' => 'unknown_channel'], 404);
        }

        if (! $channelModel->webhookTokenMatches($request->header(Channel::WEBHOOK_TOKEN_HEADER))) {
            return response()->json(['error' => 'invalid_token'], 401);
        }

        /** @var array<string, mixed> $body */
        $body = $request->json()->all();
        $eventType = is_string($body['event'] ?? null) && $body['event'] !== '' ? mb_substr($body['event'], 0, 60) : null;
        if ($eventType === null) {
            return response()->json(['error' => 'malformed_payload'], 422);
        }

        // A delivery about another Channex property is not this channel's to act on (4xx: Channex does not retry it).
        $propertyId = $body['property_id'] ?? (is_array($body['payload'] ?? null) ? ($body['payload']['property_id'] ?? null) : null);
        if (is_string($propertyId) && $propertyId !== '' && $propertyId !== (string) $channelModel->external_property_id) {
            return response()->json(['error' => 'property_mismatch'], 422);
        }

        $revisionId = is_array($body['payload'] ?? null) && is_string($body['payload']['revision_id'] ?? null) ? $body['payload']['revision_id'] : null;
        $externalEventId = $revisionId !== null && $revisionId !== ''
            ? 'revision:'.mb_substr($revisionId, 0, 80)
            : 'event:'.hash('sha256', (string) $request->getContent());

        return $tenant->forOrganization((string) $channelModel->organization_id, function () use (
            $channelModel,
            $dispatcher,
            $body,
            $externalEventId,
            $eventType,
        ): JsonResponse {
            // createOrFirst (not firstOrCreate) so two CONCURRENT deliveries of the same event resolve to one row: the
            // unique(source, external_event_id) index turns the losing INSERT into a fetch instead of a 500.
            $webhookEvent = WebhookEvent::createOrFirst(
                ['source' => 'channex', 'external_event_id' => $externalEventId],
                [
                    'channel_id' => $channelModel->getKey(),
                    'event_type' => $eventType,
                    'signature_verified' => true,
                    'payload' => $body,
                    'status' => WebhookEvent::STATUS_RECEIVED,
                    'received_at' => now(),
                ],
            );

            // Redelivery of an already-recorded event: acknowledge, don't re-enqueue.
            if ($webhookEvent->wasRecentlyCreated) {
                $dispatcher->dispatch(
                    type: 'booking_import',
                    direction: 'inbound',
                    idempotencyKey: "channex_webhook:{$channelModel->getKey()}:{$externalEventId}",
                    jobClass: ProcessChannexWebhookJob::class,
                    payloadSummary: ['webhook_event_id' => $webhookEvent->getKey()],
                    channelId: (string) $channelModel->getKey(),
                );
            }

            return response()->json(['status' => 'accepted'], 202);
        });
    }
}
