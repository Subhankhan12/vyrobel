<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;

// ⚠️⚠️ D-HEARTBEAT-URL-IN-LOG (found 2026-11-25 by an independent review; fixed the same day) — A FAILED HEARTBEAT PING NEVER WRITES ITS
// ADDRESS INTO THE LOG.
//
// Laravel's scheduler reports a failed ping with the HTTP client's exception, and its message carries the full ping URL — a secret the
// founder types. The reporting rule (App\Support\Ops\HeartbeatPingFailure, bootstrap/app.php) logs such a failure as one line naming the
// error's class, and stops the default report. Every other exception is reported exactly as before.

function vyPingLog(): string
{
    $path = rtrim(sys_get_temp_dir(), '/').'/vy-ping-'.bin2hex(random_bytes(5)).'.log';
    config([
        'logging.channels.vy_ping_test' => ['driver' => 'single', 'path' => $path, 'level' => 'debug'],
        'logging.default' => 'vy_ping_test',
    ]);

    return $path;
}

afterEach(function (): void {
    foreach (glob(rtrim(sys_get_temp_dir(), '/').'/vy-ping-*.log') ?: [] as $file) {
        @unlink($file);
    }
});

it('⚠️⚠️ a failed ping is logged by its error\'s class — the ping address appears nowhere in the log', function () {
    $url = 'https://hc-ping.com/5e3c0a4b-test-secret-ping';
    config(['ops.heartbeat_ping_url' => $url]);
    $log = vyPingLog();

    report(new ConnectException('cURL error 6: Could not resolve host: hc-ping.com (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for '.$url,
        new PsrRequest('GET', $url)));

    $written = (string) file_get_contents($log);
    expect($written)->toContain('ops.heartbeat_ping_failed')->toContain('ConnectException')
        ->and($written)->not->toContain('5e3c0a4b-test-secret-ping');
});

it('CONTROL — every other exception is reported exactly as before, in full', function () {
    config(['ops.heartbeat_ping_url' => 'https://hc-ping.com/5e3c0a4b-test-secret-ping']);
    $log = vyPingLog();

    report(new RuntimeException('an ordinary failure, logged in full'));

    expect((string) file_get_contents($log))->toContain('an ordinary failure, logged in full')
        ->not->toContain('ops.heartbeat_ping_failed');
});

it('with no ping address set, nothing is held back', function () {
    config(['ops.heartbeat_ping_url' => null]);
    $log = vyPingLog();

    report(new ConnectException('cURL error 6 for https://hc-ping.com/whatever', new PsrRequest('GET', 'https://hc-ping.com/whatever')));

    expect((string) file_get_contents($log))->toContain('hc-ping.com/whatever');
});
