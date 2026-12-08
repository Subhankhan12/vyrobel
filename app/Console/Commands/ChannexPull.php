<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Channel;
use App\Models\Scopes\OrganizationScope;
use App\Services\Channex\ChannexInbound;
use App\Support\Channex\ChannexConfig;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Release 2 · C — THE SAFETY NET FOR A MISSED WEBHOOK. For every property connected to Channex, every booking revision Channex still
 * holds unacknowledged is queued through the same path a webhook takes (keyed on the revision, so nothing is applied twice). Scheduled
 * every 10 minutes, and only when Channex is set up; one property's failure never stops the others.
 */
class ChannexPull extends Command
{
    protected $signature = 'channex:pull';

    protected $description = 'Fetch Channex bookings a webhook may have missed (safe to run any time)';

    public function handle(TenantContext $tenant, ChannexInbound $inbound): int
    {
        if (! ChannexConfig::ready()) {
            $this->line('  Channex is not set up — nothing to fetch.');

            return self::SUCCESS;
        }

        $channels = $tenant->runAsSuperAdmin(fn () => Channel::query()->withoutGlobalScopes([OrganizationScope::class])
            ->where('provider', 'channex')
            ->where('status', 'connected')
            ->whereNotNull('external_property_id')
            ->get(['id', 'organization_id']));

        $queued = 0;
        $failed = 0;
        foreach ($channels as $row) {
            try {
                $queued += $tenant->forOrganization((string) $row->organization_id, fn (): int => $inbound->pull(Channel::query()->findOrFail($row->id)));
            } catch (Throwable $e) {
                $failed++;
                $this->line('  ✗ channel '.$row->id.': '.mb_substr($e->getMessage(), 0, 200));
            }
        }

        $this->line("  {$channels->count()} connected, {$queued} booking change(s) queued, {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
