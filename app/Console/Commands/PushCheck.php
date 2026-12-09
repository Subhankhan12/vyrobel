<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PushSubscription;
use App\Support\Push\WebPushConfig;
use Illuminate\Console\Command;

/**
 * Release 2 · B — IS WEB PUSH SET UP? Read only: the two key settings (by NAME — never a value), whether the pair belongs together
 * (signed with one, checked with the other — {@see WebPushConfig::pairMatches()}), the PHP extensions the push library needs, and
 * how many devices have push on. Exit 0 = ready; 1 = something to fix (each named).
 */
class PushCheck extends Command
{
    protected $signature = 'push:check';

    protected $description = 'Is web push set up? (read only — names settings, never prints a key)';

    public function handle(): int
    {
        $problems = WebPushConfig::problems();
        if ($problems === [] && ! WebPushConfig::pairMatches()) {
            $problems[] = 'VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY are not one pair — a push signed with this private key fails against this public key';
        }
        foreach (['curl', 'mbstring', 'openssl'] as $extension) {
            if (! extension_loaded($extension)) {
                $problems[] = "the PHP extension {$extension} is not loaded (the push library needs it)";
            }
        }

        $this->line('  VAPID_PUBLIC_KEY: '.(WebPushConfig::publicKey() !== '' ? 'set' : 'not set'));
        $this->line('  VAPID_PRIVATE_KEY: '.(WebPushConfig::privateKey() !== '' ? 'set (the value is not shown)' : 'not set'));
        $this->line('  sender address (VAPID_SUBJECT, or the site): '.WebPushConfig::subject());
        $this->line('  devices with push on: '.PushSubscription::query()->count());
        // Optional: without either, the push library's maths falls back to plain PHP — slower, still correct (it is logged, never fatal).
        $this->line('  maths speed-up (gmp or bcmath): '.(extension_loaded('gmp') || extension_loaded('bcmath') ? 'present' : 'missing — pushes still work, more slowly'));

        if ($problems !== []) {
            foreach ($problems as $problem) {
                $this->line('  ✗ '.$problem);
            }
            $this->line('  → push is NOT set up. `ops/secrets.sh push-keys` makes the pair on the server.');

            return self::FAILURE;
        }

        $this->line('  ✓ push is set up: the two keys are one pair.');

        return self::SUCCESS;
    }
}
