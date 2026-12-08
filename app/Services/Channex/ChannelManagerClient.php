<?php

declare(strict_types=1);

namespace App\Services\Channex;

use App\Jobs\Sync\RetryableSyncJob;
use App\Models\Channel;

/**
 * The channel-manager seam (Channex). Bound to {@see FakeChannexClient} (in memory, no network — every test, and local development
 * when CHANNEX_FAKE is true) or {@see ChannexClient} (the real REST API — ALWAYS on production) in `AppServiceProvider::register()`.
 *
 * Release 2 · C — written against Channex's published API (docs.channex.io, read 2026-12-09): auth header `user-api-key`; ARI as
 * POST /availability and POST /restrictions; bookings as booking REVISIONS (webhook or feed → GET → acknowledge); OTAs as Channex
 * "channels". Every method throws on failure; the caller (a {@see RetryableSyncJob}) owns retry and dead-letter.
 */
interface ChannelManagerClient
{
    /** Push the current full ARI state of one room type + range. Last write wins — never a diff. */
    public function pushAri(Channel $channel, AriSnapshot $snapshot): void;

    /**
     * Push several room types at once: ONE availability call and ONE restrictions call (Channex's certification asks a full sync to
     * be exactly that).
     *
     * @param  list<AriSnapshot>  $snapshots
     * @return list<string> the warnings Channex returned for values it refused (it still answers 200)
     */
    public function pushAriMany(Channel $channel, array $snapshots): array;

    /** @param array<string, mixed> $attributes @return string the new Channex property id */
    public function createProperty(array $attributes): string;

    /** @param array<string, mixed> $attributes @return string the new Channex room type id */
    public function createRoomType(array $attributes): string;

    /** @param array<string, mixed> $attributes @return string the new Channex rate plan id */
    public function createRatePlan(array $attributes): string;

    /** @param array<string, mixed> $attributes @return string the new Channex webhook id */
    public function createWebhook(array $attributes): string;

    /** @return list<array{id: string, code: string, title: string, is_active: bool}> the OTAs connected to this Channex property */
    public function listChannels(string $externalPropertyId): array;

    public function setChannelActive(string $externalChannelId, bool $active): void;

    /** A single-use, 15-minute token for Channex's channel-setup screen for this property. */
    public function oneTimeToken(string $externalPropertyId, string $username): string;

    /** @return array<string, mixed> one booking revision: its `id` plus Channex's attributes */
    public function bookingRevision(string $revisionId): array;

    /** @return list<array<string, mixed>> the revisions not yet acknowledged (each: `id` plus attributes), oldest first */
    public function bookingFeed(string $externalPropertyId): array;

    public function acknowledgeRevision(string $revisionId): void;

    /** One read-only call that proves the key works (`channex:check`). */
    public function ping(): void;
}
