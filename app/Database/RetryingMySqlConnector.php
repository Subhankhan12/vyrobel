<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\Connectors\MySqlConnector;
use PDO;
use Throwable;

/**
 * 2026-12-12 (D-PROD-DB-BLIP) — a CONNECTION that fails for a moment is tried again, a few times, before the request gives up.
 *
 * Production's database is reached over a local socket on shared hosting, and twice (11 November, 7 December) it vanished for a
 * moment — `SQLSTATE[HY000] [2002] No such file or directory` / `Operation not permitted`: every request in those seconds answered
 * with a server error. Laravel already retries ONCE, immediately, for some of those messages — too soon to ride out a database that
 * is restarting. This waits a little between tries (0.25 s, 0.5 s, 1 s — under two seconds in all) and only for a `[2002]` "could
 * not reach the server" error AT CONNECT TIME: no statement has run yet, so trying again can never do anything twice. Any other
 * failure (a wrong password, an unknown database) is thrown at once, as before.
 */
class RetryingMySqlConnector extends MySqlConnector
{
    /** The waits between tries, in milliseconds — the number of entries is the number of EXTRA tries. */
    public const WAITS_MS = [250, 500, 1000];

    /**
     * @param  string  $dsn
     * @param  array<string, mixed>  $config
     * @param  array<int, mixed>  $options
     */
    public function createConnection($dsn, array $config, array $options): PDO
    {
        $waits = self::WAITS_MS;

        while (true) {
            try {
                return parent::createConnection($dsn, $config, $options);
            } catch (Throwable $e) {
                if ($waits === [] || ! self::unreachable($e)) {
                    throw $e;
                }
                $this->pause((int) array_shift($waits));
            }
        }
    }

    /** "Could not reach the server" — the socket or port was not there. Never a refusal that a second try would repeat. */
    public static function unreachable(Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'SQLSTATE[HY000] [2002]');
    }

    protected function pause(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }
}
