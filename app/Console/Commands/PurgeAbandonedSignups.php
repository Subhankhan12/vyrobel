<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Platform\AbandonedSignupPurge;
use Illuminate\Console\Command;

/**
 * 2026-12-12 — DEC-5 "C": the automatic clean-up of abandoned signups, daily. ⚠️ SWITCHED OFF until `platform.abandoned_purge.enabled`
 * (a literal in config/platform.php, changed only on his word): while it is off the scheduled run says so and does nothing.
 * `--dry-run` works either way and changes nothing: it reports how many organisations are abandoned and which ids it WOULD warn
 * or delete (ids only — no names, no addresses).
 */
class PurgeAbandonedSignups extends Command
{
    protected $signature = 'signups:purge-abandoned {--dry-run : report what would be warned or deleted, and change nothing}';

    protected $description = 'Warn, then delete, abandoned signups (DEC-5 C) — switched off unless config/platform.php says so.';

    public function handle(AbandonedSignupPurge $purge): int
    {
        $dry = (bool) $this->option('dry-run');
        if (! AbandonedSignupPurge::enabled() && ! $dry) {
            $this->line('The automatic clean-up of abandoned signups is switched off (config/platform.php → abandoned_purge.enabled). Nothing was done.');

            return self::SUCCESS;
        }

        $r = $purge->run($dry);
        $this->line(($dry ? '[dry run — nothing changed] ' : '')
            .'switched on: '.($r['enabled'] ? 'yes' : 'no')
            .' · mail sends: '.($r['sending'] ? 'yes' : 'no — no warning can go, so nothing is warned or deleted')
            .' · abandoned: '.$r['abandoned']
            .' · warned: '.($dry ? count($r['would_warn']) : $r['warned'])
            .' · deleted: '.($dry ? count($r['would_delete']) : $r['deleted'])
            .' · refused: '.$r['refused']
            .' · warnings withdrawn: '.$r['cleared']);
        if ($dry) {
            foreach ($r['would_warn'] as $id) {
                $this->line('  would warn   '.$id);
            }
            foreach ($r['would_delete'] as $id) {
                $this->line('  would delete '.$id);
            }
        }

        return self::SUCCESS;
    }
}
