<?php

declare(strict_types=1);

namespace App\Support\Ops;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ⚠️⚠️ D-HEARTBEAT-URL-IN-LOG (found 2026-11-25 by an independent review; fixed the same day) — A FAILED HEARTBEAT PING NEVER WRITES ITS
 * ADDRESS INTO THE LOG.
 *
 * The scheduler pings `OPS_HEARTBEAT_PING_URL` every minute (routes/console.php, `pingOnSuccessIf`). When a ping fails, Laravel's
 * scheduler REPORTS the HTTP client's exception (read in `Illuminate\Console\Scheduling\Event::pingCallback()`), and that exception's
 * message carries the full URL — so the ping address, a secret the founder types (RULES Part 1), would land in `laravel.log`. Anyone who
 * holds the address can ping the check and keep it green while the scheduler is dead.
 *
 * This is the reporting rule, registered in bootstrap/app.php: an exception whose message carries the address is logged as ONE line that
 * names the error's class and never the address, and the default report is stopped. The pinned mechanism (`pingOnSuccessIf` over
 * config, L14) is untouched.
 */
final class HeartbeatPingFailure
{
    /** `false` stops Laravel's default report (the line with the URL in it); `null` lets every other exception through untouched. */
    public static function report(Throwable $e): ?bool
    {
        $url = config('ops.heartbeat_ping_url');
        if (! is_string($url) || $url === '') {
            return null;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        $message = $e->getMessage();
        if (! str_contains($message, $url) && ($path === '' || $path === '/' || ! str_contains($message, $path))) {
            return null;
        }

        Log::warning('ops.heartbeat_ping_failed', ['error' => $e::class]);

        return false;
    }
}
