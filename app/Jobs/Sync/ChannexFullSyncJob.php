<?php

declare(strict_types=1);

namespace App\Jobs\Sync;

use App\Models\Channel;
use App\Models\ChannelMapping;
use App\Models\RoomType;
use App\Models\SyncJob;
use App\Services\Channex\AriSnapshotBuilder;
use App\Services\Channex\ChannelManagerClient;
use App\Services\Channex\ChannexSetupService;
use Carbon\CarbonImmutable;

/**
 * Release 2 · C — sends EVERYTHING for one connected property: availability, prices and restrictions for every mapped room type, from
 * today for {@see ChannexSetupService::FULL_SYNC_DAYS} days, in ONE availability call and ONE restrictions call (Channex's certification
 * asks exactly that, and at most once a day — never on a timer). After it, only changes are pushed ({@see AriPushJob}).
 *
 * Like the push, a pure reader of committed state: it writes nothing but its own log.
 */
class ChannexFullSyncJob extends RetryableSyncJob
{
    protected function process(SyncJob $syncJob): void
    {
        /** @var array{channel_id: string} $payload */
        $payload = $syncJob->payload_summary ?? [];
        $channel = Channel::query()->findOrFail($payload['channel_id']);

        if ((string) $channel->status !== 'connected') {
            $this->note($syncJob, 'warning', 'Full sync skipped — the channel is not connected.');

            return;
        }

        $start = CarbonImmutable::now()->subDay()->toDateString();   // the client drops what is already past where the property is
        $end = CarbonImmutable::now()->addDays(ChannexSetupService::FULL_SYNC_DAYS)->toDateString();

        $snapshots = [];
        $mappings = ChannelMapping::query()
            ->where('channel_id', $channel->getKey())
            ->where('kind', ChannelMapping::KIND_ROOM_TYPE)
            ->where('status', ChannelMapping::STATUS_ACTIVE)
            ->get();
        foreach ($mappings as $mapping) {
            $roomType = RoomType::query()->find($mapping->room_type_id);
            if ($roomType === null) {
                continue;
            }
            $snapshots[] = app(AriSnapshotBuilder::class)->build($channel, $roomType, (string) $mapping->external_id, $start, $end);
        }

        if ($snapshots === []) {
            $this->note($syncJob, 'warning', 'Full sync skipped — no room type is mapped.');

            return;
        }

        $warnings = app(ChannelManagerClient::class)->pushAriMany($channel, $snapshots);
        $this->note($syncJob, $warnings === [] ? 'info' : 'warning', 'Full sync sent.', [
            'room_types' => count($snapshots),
            'days' => ChannexSetupService::FULL_SYNC_DAYS,
            'warnings' => array_slice($warnings, 0, 20),
        ]);
    }
}
