<?php

declare(strict_types=1);

namespace App\Jobs\Sync;

use App\Models\Channel;
use App\Models\SyncJob;
use App\Services\Channex\ChannexSetupService;

/**
 * Release 2 · C — connects one property to Channex ({@see ChannexSetupService::connect()}). Every step skips what is already done, so
 * the backbone's retries finish a connect that failed half way rather than starting a second one.
 */
class ChannexConnectJob extends RetryableSyncJob
{
    protected function process(SyncJob $syncJob): void
    {
        /** @var array{channel_id: string} $payload */
        $payload = $syncJob->payload_summary ?? [];

        app(ChannexSetupService::class)->connect(Channel::query()->findOrFail($payload['channel_id']));
    }
}
