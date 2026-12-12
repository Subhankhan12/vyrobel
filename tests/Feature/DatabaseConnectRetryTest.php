<?php

declare(strict_types=1);

use App\Database\RetryingMySqlConnector;
use Illuminate\Support\Facades\DB;

/**
 * 2026-12-12 (D-PROD-DB-BLIP) — a database that cannot be reached for a moment is tried again after short waits; anything else is
 * thrown at once. The connector below stands in for the server: it fails a set number of times, then answers.
 */
function retryConnector(array $failures): RetryingMySqlConnector
{
    return new class($failures) extends RetryingMySqlConnector
    {
        public int $attempts = 0;

        /** @var list<int> */
        public array $paused = [];

        public function __construct(private array $failures) {}

        public function createPdoConnection($dsn, $username, #[SensitiveParameter] $password, $options)
        {
            $this->attempts++;
            if (($message = array_shift($this->failures)) !== null) {
                throw new PDOException($message);
            }

            return new PDO('sqlite::memory:');
        }

        protected function pause(int $milliseconds): void
        {
            $this->paused[] = $milliseconds;   // no real sleeping in a test
        }
    };
}

it('rides out a database that vanished for a moment — waits, tries again, connects', function () {
    $c = retryConnector(['SQLSTATE[HY000] [2002] No such file or directory', 'SQLSTATE[HY000] [2002] Operation not permitted']);

    expect($c->createConnection('mysql:host=localhost', [], []))->toBeInstanceOf(PDO::class)
        ->and($c->paused)->not->toBe([])
        ->and(array_sum($c->paused))->toBeLessThan(2000);
});

it('gives up after its few tries, and throws the real error', function () {
    $c = retryConnector(array_fill(0, 20, 'SQLSTATE[HY000] [2002] No such file or directory'));

    expect(fn () => $c->createConnection('mysql:host=localhost', [], []))->toThrow(PDOException::class, '[2002]');
    expect($c->paused)->toBe(RetryingMySqlConnector::WAITS_MS);
});

it('never waits and retries a refusal a second try would repeat — an unknown database', function () {
    // (not "[1045] Access denied": Laravel's own detector counts that one as a lost connection and retries it once, at once)
    $c = retryConnector(['SQLSTATE[HY000] [1049] Unknown database \'nope\'']);

    expect(fn () => $c->createConnection('mysql:host=localhost', [], []))->toThrow(PDOException::class, '[1049]');
    expect($c->attempts)->toBe(1)->and($c->paused)->toBe([]);
});

it('is the connector the app uses for the mysql driver', function () {
    expect(app('db.connector.mysql'))->toBeInstanceOf(RetryingMySqlConnector::class)
        ->and(DB::connection()->getPdo())->toBeInstanceOf(PDO::class);
});
