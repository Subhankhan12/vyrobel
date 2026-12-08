<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Channex\ChannelManagerClient;
use App\Services\Channex\ChannexRequestFailed;
use App\Support\Channex\ChannexConfig;
use Illuminate\Console\Command;
use Throwable;

/**
 * Release 2 · C — IS CHANNEX SET UP? Read only: the settings by NAME (never a value), which Channex they point at, whether the app
 * talks to the real Channex or the practice one, and ONE read-only call that proves the key works. Exit 0 = ready; 1 = something to
 * fix (each named).
 */
class ChannexCheck extends Command
{
    protected $signature = 'channex:check';

    protected $description = 'Is Channex set up? (read only — names settings, never prints the key)';

    public function handle(ChannelManagerClient $client): int
    {
        $this->line('  CHANNEX_API_KEY: '.(ChannexConfig::apiKey() !== '' ? 'set (the value is not shown)' : 'not set'));
        $this->line('  CHANNEX_BASE_URL: '.(ChannexConfig::mode() ?? 'not one of Channex\'s two addresses'));
        $practice = ChannexConfig::practice();
        $this->line('  client: '.($practice ? 'PRACTICE (CHANNEX_FAKE is on — nothing is sent to Channex)' : 'real Channex'));

        $problems = ChannexConfig::problems();
        if ($problems !== []) {
            foreach ($problems as $problem) {
                $this->line('  ✗ '.$problem);
            }
            $this->line('  → Channex is NOT set up. `ops/secrets.sh channex` sets both on the server.');

            return self::FAILURE;
        }

        try {
            $client->ping();
        } catch (ChannexRequestFailed $e) {
            $this->line('  ✗ Channex refused the call: '.$e->getMessage());
            if ($e->isAuthProblem()) {
                $this->line('  → the key is wrong, revoked, or belongs to the other Channex (staging and production keys differ).');
            }

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->line('  ✗ Channex could not be reached: '.mb_substr($e->getMessage(), 0, 200));

            return self::FAILURE;
        }

        $this->line('  ✓ Channex answered and accepted the key'.($practice ? ' (practice client — no real call was made).' : '.'));

        return self::SUCCESS;
    }
}
