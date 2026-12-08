<?php

declare(strict_types=1);

namespace App\Services\Channex;

use App\Jobs\Sync\ChannexConnectJob;
use App\Jobs\Sync\ChannexFullSyncJob;
use App\Models\Channel;
use App\Models\ChannelMapping;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\Unit;
use App\Services\ChannelConnectionService;
use App\Services\SyncJobDispatcher;
use App\Support\Channex\ChannexConfig;
use App\Support\Events\AuditEventRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Release 2 · C — CONNECTING A PROPERTY TO CHANNEX, and what an operator does with the connection afterwards.
 *
 * Connecting builds the property's twin in Channex from what Vyrobel already has — the property, every room type (with its count of
 * active units and its occupancy) and every rate plan on sale — maps each one, registers the webhook that brings bookings back, and
 * sends one FULL sync (500 days of availability, prices and restrictions: Channex's certification asks exactly one call of each).
 * The OTAs themselves (Booking.com, Airbnb, Expedia, Vrbo) are then connected in CHANNEX'S OWN channel screen, which a one-time link
 * opens — the OTA logins and listing ids are typed there, never here.
 *
 * ⚠️ EVERY STEP SKIPS WHAT IS ALREADY DONE (each Channex id is saved the moment it exists), so a connect that failed half way is
 * finished by trying again — never a second property in Channex. It runs as a queued job: a dozen calls to Channex is too long
 * for a page request on the shared host.
 *
 * ⚠️ NOTHING HAPPENS UNTIL CHANNEX IS SET UP ({@see ChannexConfig::ready()}) — every entry point refuses first.
 */
class ChannexSetupService
{
    /** The events the webhook asks Channex for (docs: webhook-collection). Messages and reviews are not taken here. */
    public const WEBHOOK_EVENTS = 'booking_new;booking_modification;booking_cancellation;non_acked_booking;new_channel;updated_channel;activate_channel;deactivate_channel;disconnect_channel;disconnect_listing;sync_error;rate_error';

    /** Days of ARI a full sync sends — Channex's default inventory length and its certification figure. */
    public const FULL_SYNC_DAYS = 500;

    /** Channex: "full sync at most once per 24 hours, never on a timer". */
    public const FULL_SYNC_MIN_HOURS = 24;

    public function __construct(
        private ChannelManagerClient $client,
        private ChannelConnectionService $connections,
        private ChannexInbound $inbound,
        private SyncJobDispatcher $dispatcher,
        private AuditEventRecorder $audit,
    ) {}

    /** Begin (or finish) connecting a property: the channel row now, the Channex calls in a queued job. */
    public function start(Property $property, ?string $actorId = null): Channel
    {
        $this->assertReady();

        $channel = Channel::withTrashed()
            ->where('property_id', $property->getKey())
            ->where('provider', 'channex')
            ->first();
        if ($channel === null) {
            $channel = Channel::create([
                'organization_id' => $property->organization_id,
                'property_id' => $property->getKey(),
                'provider' => 'channex',
                'name' => 'Channex',
                'status' => 'disconnected',
            ]);
        } elseif ($channel->trashed()) {
            $channel->restore();
        }

        $this->dispatcher->dispatch(
            type: 'channex_connect',
            direction: 'outbound',
            idempotencyKey: 'channex_connect:'.$channel->getKey().':'.Str::ulid(),
            jobClass: ChannexConnectJob::class,
            payloadSummary: ['channel_id' => (string) $channel->getKey()],
            channelId: (string) $channel->getKey(),
        );

        $this->audit->record('channel.connect_requested', $channel, null, ['property_id' => (string) $property->getKey()],
            actorType: $actorId !== null ? 'user' : null, actorId: $actorId);

        return $channel;
    }

    /** The job's body. Idempotent step by step. */
    public function connect(Channel $channel): void
    {
        $this->assertReady();
        $property = Property::query()->findOrFail($channel->property_id);

        // 1 · the property
        if ($channel->external_property_id === null || $channel->external_property_id === '') {
            $id = $this->client->createProperty($this->propertyAttributes($property));
            $channel->forceFill(['external_property_id' => $id])->save();
        }
        $externalPropertyId = (string) $channel->external_property_id;

        // 2 · every real room type (a virtual one sells nothing of its own)
        $roomTypes = RoomType::query()->where('property_id', $property->getKey())->where('is_virtual', false)->orderBy('name')->get();
        $roomTypeExternal = [];
        $occupancy = [];
        foreach ($roomTypes as $roomType) {
            $adults = max(1, (int) ($roomType->max_adults ?: $roomType->std_occupancy ?: 2));
            $occupancy[(string) $roomType->getKey()] = $adults;
            $mapping = $this->mapping($channel, ChannelMapping::KIND_ROOM_TYPE, 'room_type_id', (string) $roomType->getKey());
            if ($mapping === null) {
                $externalId = $this->client->createRoomType([
                    'property_id' => $externalPropertyId,
                    'title' => mb_substr((string) $roomType->name, 0, 255),
                    'count_of_rooms' => max(1, Unit::query()->where('room_type_id', $roomType->getKey())->where('is_active', true)->count()),
                    'occ_adults' => $adults,
                    'occ_children' => max(0, (int) $roomType->max_children),
                    'occ_infants' => 0,
                ]);
                $mapping = $this->saveMapping($channel, ChannelMapping::KIND_ROOM_TYPE, ['room_type_id' => (string) $roomType->getKey()], $externalId);
            }
            $this->connections->activateMapping($mapping);
            $roomTypeExternal[(string) $roomType->getKey()] = (string) $mapping->external_id;
        }

        // 3 · every rate plan on sale under a mapped room type
        $plans = RatePlan::query()->whereIn('room_type_id', array_keys($roomTypeExternal))->where('is_active', true)->orderBy('name')->get();
        foreach ($plans as $plan) {
            $mapping = $this->mapping($channel, ChannelMapping::KIND_RATE_PLAN, 'rate_plan_id', (string) $plan->getKey());
            if ($mapping === null) {
                $externalId = $this->client->createRatePlan([
                    'property_id' => $externalPropertyId,
                    'room_type_id' => $roomTypeExternal[(string) $plan->room_type_id],
                    'title' => mb_substr((string) $plan->name, 0, 255),
                    'currency' => (string) ($property->currency ?: $plan->currency),
                    'sell_mode' => 'per_room',
                    'rate_mode' => 'manual',
                    'options' => [['occupancy' => $occupancy[(string) $plan->room_type_id] ?? 2, 'is_primary' => true]],
                ]);
                $mapping = $this->saveMapping($channel, ChannelMapping::KIND_RATE_PLAN, ['rate_plan_id' => (string) $plan->getKey()], $externalId);
            }
            $this->connections->activateMapping($mapping);
        }

        // 4 · the webhook that brings bookings back, with this channel's own token (only its hash is kept)
        $settings = $channel->settings ?? [];
        if (! is_string($settings['webhook_id'] ?? null) || $settings['webhook_id'] === '') {
            $token = Str::random(48);
            $channel->forceFill(['webhook_token_hash' => hash('sha256', $token)])->save();
            $webhookId = $this->client->createWebhook([
                'property_id' => $externalPropertyId,
                'callback_url' => route('webhooks.channex', ['channel' => $channel->getKey()]),
                'event_mask' => self::WEBHOOK_EVENTS,
                'is_active' => true,
                'send_data' => true,
                'headers' => [Channel::WEBHOOK_TOKEN_HEADER => $token],
            ]);
            $settings['webhook_id'] = $webhookId;
            $channel->forceFill(['settings' => $settings])->save();
        }

        // 5 · connected: from here every inventory change pushes
        $this->connections->connect($channel);

        // 6 · the OTAs already in Channex for this property (none, for a new one) — a failure here is not a failed connect
        try {
            $this->inbound->refreshOtas($channel);
        } catch (\Throwable) {
            // the page's Refresh reads them again
        }

        // 7 · one full sync
        $this->queueFullSync($channel);
    }

    /** "Send everything to Channex now" — at most once a day (Channex's rule), and only for a connected channel. */
    public function fullSync(Channel $channel, ?string $actorId = null): bool
    {
        $this->assertReady();
        if ((string) $channel->status !== 'connected') {
            throw new RuntimeException('not_connected');
        }
        $last = ($channel->settings ?? [])['full_sync_at'] ?? null;
        if (is_string($last) && Carbon::parse($last)->gt(Carbon::now()->subHours(self::FULL_SYNC_MIN_HOURS))) {
            return false;
        }

        $this->queueFullSync($channel);
        $this->audit->record('channel.full_sync_requested', $channel, null, null, actorType: $actorId !== null ? 'user' : null, actorId: $actorId);

        return true;
    }

    /** Switch one OTA on or off in Channex, then re-read the list. */
    public function setOtaActive(Channel $channel, string $otaId, bool $active, ?string $actorId = null): void
    {
        $this->assertReady();
        $known = collect(($channel->settings ?? [])['otas'] ?? [])->firstWhere('id', $otaId);
        if (! is_array($known)) {
            throw new RuntimeException('unknown_ota');
        }

        $this->client->setChannelActive($otaId, $active);
        $this->inbound->refreshOtas($channel);

        $this->audit->record($active ? 'channel.ota_activated' : 'channel.ota_deactivated', $channel, ['is_active' => ! $active],
            ['is_active' => $active, 'ota' => (string) ($known['code'] ?? '')], actorType: $actorId !== null ? 'user' : null, actorId: $actorId);
    }

    /** The one-time link to Channex's channel screen for this property (single use, 15 minutes). */
    public function channelSetupLink(Channel $channel, string $username): string
    {
        $this->assertReady();
        $externalPropertyId = (string) $channel->external_property_id;
        if ($externalPropertyId === '') {
            throw new RuntimeException('not_connected');
        }
        $token = $this->client->oneTimeToken($externalPropertyId, $username);

        return ChannexConfig::server().'/auth/exchange?'.http_build_query([
            'oauth_session_key' => $token,
            'app_mode' => 'headless',
            'redirect_to' => '/channels',
            'property_id' => $externalPropertyId,
            'channels' => implode(',', array_keys(ChannexConfig::OTAS)),
        ]);
    }

    /** Stop pushing to Channex. Bookings Channex still sends are still taken in (a sold room is real — F-52). */
    public function disconnect(Channel $channel): void
    {
        $this->connections->disconnect($channel);
    }

    private function queueFullSync(Channel $channel): void
    {
        $settings = $channel->settings ?? [];
        $settings['full_sync_at'] = Carbon::now()->toIso8601String();
        $channel->forceFill(['settings' => $settings])->save();

        $this->dispatcher->dispatch(
            type: 'ari_full_sync',
            direction: 'outbound',
            idempotencyKey: 'channex_full_sync:'.$channel->getKey().':'.Str::ulid(),
            jobClass: ChannexFullSyncJob::class,
            payloadSummary: ['channel_id' => (string) $channel->getKey()],
            channelId: (string) $channel->getKey(),
        );
    }

    /** @return array<string, mixed> */
    private function propertyAttributes(Property $property): array
    {
        $address = is_array($property->address) ? $property->address : [];
        $attributes = [
            'title' => mb_substr((string) $property->name, 0, 255),
            'currency' => strtoupper((string) $property->currency),
            'timezone' => (string) ($property->timezone ?: 'UTC'),
            'property_type' => match ((string) $property->type) {
                'aparthotel' => 'apart_hotel',
                'serviced_apartment', 'apartment_building', 'apartment' => 'apartment',
                'villa' => 'villa',
                'hostel' => 'hostel',
                'guest_house' => 'guest_house',
                'resort' => 'resort',
                default => 'hotel',
            },
            'settings' => [
                'min_stay_type' => 'arrival',
                'state_length' => self::FULL_SYNC_DAYS,
                'allow_availability_autoupdate_on_modification' => true,
                'allow_availability_autoupdate_on_cancellation' => true,
            ],
        ];
        foreach (['city' => 'city', 'region' => 'state'] as $from => $to) {
            if (is_string($address[$from] ?? null) && trim($address[$from]) !== '') {
                $attributes[$to] = mb_substr(trim($address[$from]), 0, 255);
            }
        }
        if (is_string($address['country'] ?? null) && preg_match('/^[A-Za-z]{2}$/', trim($address['country'])) === 1) {
            $attributes['country'] = strtoupper(trim($address['country']));
        }
        if ($property->lat !== null && $property->lng !== null) {
            $attributes['latitude'] = (string) $property->lat;
            $attributes['longitude'] = (string) $property->lng;
        }

        return $attributes;
    }

    private function mapping(Channel $channel, string $kind, string $column, string $id): ?ChannelMapping
    {
        return ChannelMapping::query()->where('channel_id', $channel->getKey())->where('kind', $kind)->where($column, $id)->first();
    }

    /** @param array<string, string> $target */
    private function saveMapping(Channel $channel, string $kind, array $target, string $externalId): ChannelMapping
    {
        // A soft-deleted mapping still holds the unique (channel, room type|rate plan) slot: bring it back with the new id.
        $existing = ChannelMapping::withTrashed()->where('channel_id', $channel->getKey())->where($target)->first();
        if ($existing !== null) {
            $existing->restore();
            $existing->forceFill(['kind' => $kind, 'external_id' => $externalId, 'status' => ChannelMapping::STATUS_PENDING])->save();

            return $existing;
        }

        return ChannelMapping::create([
            'organization_id' => $channel->organization_id,
            'channel_id' => $channel->getKey(),
            'kind' => $kind,
            ...$target,
            'external_id' => $externalId,
            'status' => ChannelMapping::STATUS_PENDING,
        ]);
    }

    private function assertReady(): void
    {
        if (! ChannexConfig::ready()) {
            throw new ChannexNotSetUp(ChannexConfig::problems());
        }
    }
}
