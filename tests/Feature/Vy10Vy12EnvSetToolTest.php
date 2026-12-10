<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;
use Symfony\Component\Process\Process;

// ⚠️⚠️ VY-10 / VY-12 (2026-11-25) — THE ONE WAY A SETTING IS WRITTEN INTO THE SERVER'S .env: `ops/host/env-set.php`.
//
// His steps (the mailbox password, the backup passphrase, the heartbeat address) end with a value in the server's shared .env. A
// hand edit can break a line nobody reads back, lose the old file, or leave a secret in a shell history. The tool takes a secret on
// STANDARD INPUT only, prints its NAME only, keeps the old file, writes by rename, and proves the write by parsing the whole new file
// with phpdotenv (Laravel's own parser): the key reads back exactly, every other key reads back unchanged — or nothing is written.
//
// These tests run the script as a separate process, exactly as the host does.

function vyEnvSandbox(string $env = ''): array
{
    // the system temp folder, NOT storage/: the tool rightly refuses a passphrase file under any `/storage/`
    $root = rtrim(sys_get_temp_dir(), '/').'/vy-envset-'.bin2hex(random_bytes(5));
    File::ensureDirectoryExists($root.'/app');
    $envPath = $root.'/app/.env';
    File::put($envPath, $env !== '' ? $env : implode("\n", [
        'APP_NAME=Vyrobel',
        'APP_KEY=base64:dGVzdC1rZXktbm90LWEtcmVhbC1vbmUtMTIzNDU2Nzg=',
        'MAIL_MAILER=log',
        'MAIL_HOST=smtp.example.test',
        'MAIL_USERNAME=contact@example.test',
        'MAIL_FROM_ADDRESS="contact@example.test"',
        '# a comment line stays',
        'DB_PASSWORD="quoted value with spaces"',
        '',
    ]));
    chmod($envPath, 0600);

    return ['root' => $root, 'env' => $envPath, 'backups' => $root.'/env-backups'];
}

/** @param list<string> $args */
function vyEnvSet(array $s, array $args, ?string $stdin = null): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('ops/host/env-set.php'), '--env='.$s['env'], '--backups='.$s['backups'], '--autoload='.base_path('vendor/autoload.php'), ...$args],
        null, null, $stdin, 30,
    );
    $process->run();

    return $process;
}

afterEach(function (): void {
    foreach (glob(rtrim(sys_get_temp_dir(), '/').'/vy-envset-*') ?: [] as $dir) {
        File::deleteDirectory($dir);
    }
});

it('⚠️⚠️ writes a secret from standard input, never prints it, and leaves every other setting exactly as it was', function () {
    $s = vyEnvSandbox();
    $before = Dotenv\Dotenv::parse((string) file_get_contents($s['env']));
    $secret = 'N3w-Mailbox-P@ss with spaces #and$dollar\'quote"';

    $p = vyEnvSet($s, ['secret', 'MAIL_PASSWORD'], $secret."\n");

    expect($p->getExitCode())->toBe(0, $p->getErrorOutput());
    expect($p->getOutput().$p->getErrorOutput())->not->toContain('N3w-Mailbox')
        ->and($p->getOutput())->toContain('MAIL_PASSWORD: set — read back');

    $after = Dotenv\Dotenv::parse((string) file_get_contents($s['env']));
    expect($after['MAIL_PASSWORD'])->toBe($secret);
    foreach ($before as $name => $value) {
        expect($after[$name])->toBe($value);
    }
    expect(sprintf('%o', fileperms($s['env']) & 0777))->toBe('600');
    expect(file_get_contents($s['env']))->toContain('# a comment line stays');
});

it('⚠️ keeps the previous .env, mode 600, before replacing it', function () {
    $s = vyEnvSandbox();
    $original = (string) file_get_contents($s['env']);

    vyEnvSet($s, ['secret', 'MAIL_PASSWORD'], "first-value\n");

    $saved = glob($s['backups'].'/.env.*.before-MAIL_PASSWORD') ?: [];
    expect($saved)->toHaveCount(1);
    expect(file_get_contents($saved[0]))->toBe($original);
    expect(sprintf('%o', fileperms($saved[0]) & 0777))->toBe('600');
});

it('replaces an existing line in place, and a duplicate line of the same key is dropped — one definition', function () {
    $s = vyEnvSandbox("A=1\nMAIL_MAILER=log\nB=2\nMAIL_MAILER=smtp\nC=3\n");

    $p = vyEnvSet($s, ['set', 'MAIL_MAILER', 'smtp']);

    expect($p->getExitCode())->toBe(0, $p->getErrorOutput());
    expect(file_get_contents($s['env']))->toBe("A=1\nMAIL_MAILER=smtp\nB=2\nC=3\n");
    expect($p->getOutput())->toContain('MAIL_MAILER: smtp — read back');
});

it('⚠️ refuses a secret key from an argument, a plain key from standard input, and any key not on its list', function () {
    $s = vyEnvSandbox();
    $original = (string) file_get_contents($s['env']);

    expect(vyEnvSet($s, ['set', 'MAIL_PASSWORD', 'typed-on-the-command-line'])->getExitCode())->toBe(2);
    expect(vyEnvSet($s, ['secret', 'MAIL_MAILER'], "smtp\n")->getExitCode())->toBe(2);
    expect(vyEnvSet($s, ['secret', 'APP_KEY'], "base64:x\n")->getExitCode())->toBe(2);
    expect(vyEnvSet($s, ['set', 'DB_PASSWORD', 'x'])->getExitCode())->toBe(2);
    expect(vyEnvSet($s, ['set', 'MAIL_MAILER', 'postmark'])->getExitCode())->toBe(2);

    expect(file_get_contents($s['env']))->toBe($original);
    expect(glob($s['backups'].'/.env.*') ?: [])->toBe([]);
});

it('refuses an empty value, or one with a line break in it, and writes nothing', function () {
    $s = vyEnvSandbox();
    $original = (string) file_get_contents($s['env']);

    expect(vyEnvSet($s, ['secret', 'MAIL_PASSWORD'], "\n")->getExitCode())->toBe(1);
    expect(vyEnvSet($s, ['secret', 'MAIL_PASSWORD'], "line-one\nline-two\n")->getExitCode())->toBe(1);

    expect(file_get_contents($s['env']))->toBe($original);
});

it('takes a heartbeat address only from a known ping service, over https', function () {
    $s = vyEnvSandbox();

    expect(vyEnvSet($s, ['secret', 'OPS_HEARTBEAT_PING_URL'], "http://hc-ping.com/abc\n")->getExitCode())->toBe(1);
    expect(vyEnvSet($s, ['secret', 'OPS_HEARTBEAT_PING_URL'], "https://evil.example/hc-ping.com\n")->getExitCode())->toBe(1);

    $ok = vyEnvSet($s, ['secret', 'OPS_HEARTBEAT_PING_URL'], "https://hc-ping.com/0f1e2d3c-test\n");
    expect($ok->getExitCode())->toBe(0, $ok->getErrorOutput())
        ->and($ok->getOutput())->not->toContain('0f1e2d3c');
    expect(Dotenv\Dotenv::parse((string) file_get_contents($s['env']))['OPS_HEARTBEAT_PING_URL'])->toBe('https://hc-ping.com/0f1e2d3c-test');
});

it('⚠️⚠️ writes the backup passphrase into a file OUTSIDE the application (600, its folder 700) and sets only the PATH in .env', function () {
    $s = vyEnvSandbox();
    $path = $s['root'].'/secrets/backup-passphrase';

    $p = vyEnvSet($s, ['secret-file', 'OPS_BACKUP_PASSPHRASE_FILE', $path], "a long passphrase typed by him\n");

    expect($p->getExitCode())->toBe(0, $p->getErrorOutput());
    expect($p->getOutput())->not->toContain('typed by him');
    expect(trim((string) file_get_contents($path)))->toBe('a long passphrase typed by him');
    expect(sprintf('%o', fileperms($path) & 0777))->toBe('600');
    expect(sprintf('%o', fileperms(dirname($path)) & 0777))->toBe('700');
    $env = (string) file_get_contents($s['env']);
    expect($env)->not->toContain('typed by him');
    expect(Dotenv\Dotenv::parse($env)['OPS_BACKUP_PASSPHRASE_FILE'])->toBe($path);
});

it('⚠️ refuses a passphrase file inside the application — under a release, the web root, storage or vendor', function () {
    $s = vyEnvSandbox();

    foreach (['/x/public_html/pass', '/x/releases/rel_A/pass', '/x/storage/pass', '/x/vendor/pass', 'relative/pass'] as $bad) {
        expect(vyEnvSet($s, ['secret-file', 'OPS_BACKUP_PASSPHRASE_FILE', $bad], "pass\n")->getExitCode())->toBe(2);
    }
    expect(Dotenv\Dotenv::parse((string) file_get_contents($s['env'])))->not->toHaveKey('OPS_BACKUP_PASSPHRASE_FILE');
});

it('refuses to touch a .env that does not parse', function () {
    $s = vyEnvSandbox("GOOD=1\nBROKEN=\"unterminated\n");
    $original = (string) file_get_contents($s['env']);

    expect(vyEnvSet($s, ['set', 'MAIL_MAILER', 'smtp'])->getExitCode())->toBe(1);
    expect(file_get_contents($s['env']))->toBe($original);
});

it('⚠️⚠️ a NEW backup passphrase never overwrites the old one in silence: the previous file is kept (600) — old archives still need it', function () {
    $s = vyEnvSandbox();
    $path = $s['root'].'/secrets/backup-passphrase';

    expect(vyEnvSet($s, ['secret-file', 'OPS_BACKUP_PASSPHRASE_FILE', $path], "the first passphrase, used for old archives\n")->getExitCode())->toBe(0);
    $second = vyEnvSet($s, ['secret-file', 'OPS_BACKUP_PASSPHRASE_FILE', $path], "a second, different passphrase\n");

    expect($second->getExitCode())->toBe(0, $second->getErrorOutput());
    expect($second->getOutput())->toContain('the PREVIOUS one is kept')->not->toContain('first passphrase');
    expect(trim((string) file_get_contents($path)))->toBe('a second, different passphrase');
    $kept = glob($path.'.*.previous') ?: [];
    expect($kept)->toHaveCount(1);
    expect(trim((string) file_get_contents($kept[0])))->toBe('the first passphrase, used for old archives');
    expect(sprintf('%o', fileperms($kept[0]) & 0777))->toBe('600');
});

it('⚠️ D-ENV-BACKUPS-ACCUMULATE: it keeps only its own newest 10 copies of .env — and never touches copies other tools made', function () {
    $s = vyEnvSandbox();
    File::ensureDirectoryExists($s['backups']);
    for ($i = 1; $i <= 12; $i++) {
        $old = $s['backups'].sprintf('/.env.202601%02dT000000Z.before-MAIL_MAILER', $i);
        File::put($old, "OLD=$i\n");
        touch($old, strtotime('2026-01-01') + $i * 3600);
    }
    File::put($s['backups'].'/.env.bak.pre-google', "OTHER=1\n");   // another pass's copy, another name
    touch($s['backups'].'/.env.bak.pre-google', strtotime('2025-12-01'));

    $p = vyEnvSet($s, ['set', 'MAIL_MAILER', 'smtp']);

    expect($p->getExitCode())->toBe(0, $p->getErrorOutput());
    $mine = glob($s['backups'].'/.env.*.before-*') ?: [];
    expect($mine)->toHaveCount(10);
    expect(file_exists($s['backups'].'/.env.20260101T000000Z.before-MAIL_MAILER'))->toBeFalse();   // the oldest went
    expect(file_exists($s['backups'].'/.env.bak.pre-google'))->toBeTrue();                          // not this tool's: kept
    expect($p->getOutput())->toContain('older copy(ies) this tool made removed');
});

// ── Release 2 · A10 — Stripe's two key sets (`ops/secrets.sh stripe-test | stripe-live | stripe-mode`) ─────────────────────────────

it('⚠️⚠️ Release 2 · A10: a Stripe secret key arrives on standard input only, of its OWN mode — the wrong kind is refused, never named', function () {
    $s = vyEnvSandbox();
    $original = (string) file_get_contents($s['env']);
    $live = 'sk_live_'.str_repeat('L1v3', 6);
    $publishable = 'pk_test_'.str_repeat('Pub1', 6);

    // a LIVE key typed into the TEST set, a publishable key typed as the secret, a webhook secret that is not one
    foreach ([['STRIPE_TEST_SECRET', $live], ['STRIPE_TEST_SECRET', $publishable], ['STRIPE_LIVE_SECRET', 'sk_test_'.str_repeat('a', 24)],
        ['STRIPE_TEST_WEBHOOK_SECRET', 'sk_test_'.str_repeat('b', 24)], ['STRIPE_LIVE_CONNECT_WEBHOOK_SECRET', 'whsec_short']] as [$key, $value]) {
        $p = vyEnvSet($s, ['secret', $key], $value."\n");
        expect($p->getExitCode())->toBe(1, $key)
            ->and($p->getOutput().$p->getErrorOutput())->not->toContain($value)
            ->and($p->getErrorOutput())->toContain('nothing was written');
    }
    // and a secret key never from an argument
    expect(vyEnvSet($s, ['set', 'STRIPE_TEST_SECRET', 'sk_test_'.str_repeat('c', 24)])->getExitCode())->toBe(2);
    expect(file_get_contents($s['env']))->toBe($original);

    $good = 'sk_test_'.str_repeat('G00d', 6);
    $p = vyEnvSet($s, ['secret', 'STRIPE_TEST_SECRET'], $good."\n");
    expect($p->getExitCode())->toBe(0, $p->getErrorOutput())
        ->and($p->getOutput())->not->toContain($good)
        ->and(Dotenv\Dotenv::parse((string) file_get_contents($s['env']))['STRIPE_TEST_SECRET'])->toBe($good);

    $hook = 'whsec_'.str_repeat('W3bh00k', 4);
    expect(vyEnvSet($s, ['secret', 'STRIPE_TEST_CONNECT_WEBHOOK_SECRET'], $hook."\n")->getExitCode())->toBe(0)
        ->and(vyEnvSet($s, ['secret', 'STRIPE_LIVE_SECRET'], 'rk_live_'.str_repeat('R', 24)."\n")->getExitCode())->toBe(0);
});

it('Release 2 · A10: the Stripe switches and publishable keys take only their own values', function () {
    $s = vyEnvSandbox();

    expect(vyEnvSet($s, ['set', 'STRIPE_TEST_PUBLISHABLE', 'pk_live_'.str_repeat('x', 24)])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'STRIPE_LIVE_PUBLISHABLE', 'pk_test_'.str_repeat('x', 24)])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'STRIPE_MODE', 'Live'])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'STRIPE_MODE', 'production'])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'STRIPE_FAKE', '0'])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'STRIPE_LIVE_CONFIRMED', 'yes'])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['secret', 'STRIPE_MODE'], "live\n")->getExitCode())->toBe(2);

    expect(vyEnvSet($s, ['set', 'STRIPE_TEST_PUBLISHABLE', 'pk_test_'.str_repeat('P', 24)])->getExitCode())->toBe(0)
        ->and(vyEnvSet($s, ['set', 'STRIPE_MODE', 'test'])->getExitCode())->toBe(0)
        ->and(vyEnvSet($s, ['set', 'STRIPE_FAKE', 'false'])->getExitCode())->toBe(0)
        ->and(vyEnvSet($s, ['set', 'STRIPE_LIVE_CONFIRMED', 'false'])->getExitCode())->toBe(0);

    $env = Dotenv\Dotenv::parse((string) file_get_contents($s['env']));
    expect($env['STRIPE_MODE'])->toBe('test')->and($env['STRIPE_FAKE'])->toBe('false')->and($env['STRIPE_LIVE_CONFIRMED'])->toBe('false');
});

it('Release 2 · A10: ops/secrets.sh offers the three Stripe steps, and refuses to run without a terminal', function () {
    $p = new Process(['bash', '-n', base_path('ops/secrets.sh')]);
    $p->run();
    expect($p->getExitCode())->toBe(0, $p->getErrorOutput());

    $usage = new Process(['bash', base_path('ops/secrets.sh')]);
    $usage->run();
    expect($usage->getExitCode())->toBe(2)
        ->and($usage->getOutput())->toContain('stripe-test')->toContain('stripe-live')->toContain('stripe-mode test|live|off');

    // no terminal (a session, a pipe): refused before anything is asked or sent
    $noTty = new Process(['bash', base_path('ops/secrets.sh'), 'stripe-test'], null, null, "sk_test_x\n");
    $noTty->run();
    expect($noTty->getExitCode())->not->toBe(0)
        ->and($noTty->getErrorOutput())->toContain('run this yourself, in Terminal');
});

// ── Release 2 · B — the web-push key pair (`ops/secrets.sh push-keys`: made on the server, piped into this tool) ───────────────────

it('⚠️⚠️ Release 2 · B: the web-push private key arrives on standard input only, in its own shape, and is never printed', function () {
    $s = vyEnvSandbox();
    $original = (string) file_get_contents($s['env']);
    $pair = VAPID::createVapidKeys();

    // the public key where the private key belongs, a short one, and the private key from an argument (it would show in `ps`)
    foreach ([$pair['publicKey'], substr($pair['privateKey'], 0, 40), $pair['privateKey'].'='] as $wrong) {
        $p = vyEnvSet($s, ['secret', 'VAPID_PRIVATE_KEY'], $wrong."\n");
        expect($p->getExitCode())->toBe(1)
            ->and($p->getOutput().$p->getErrorOutput())->not->toContain($wrong)
            ->and($p->getErrorOutput())->toContain('not a web-push private key');
    }
    expect(vyEnvSet($s, ['set', 'VAPID_PRIVATE_KEY', $pair['privateKey']])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['secret', 'VAPID_PUBLIC_KEY'], $pair['publicKey']."\n")->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'VAPID_PUBLIC_KEY', $pair['privateKey']])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'VAPID_SUBJECT', 'http://vyrobel.com'])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'VAPID_SUBJECT', 'mailto:nobody'])->getExitCode())->toBe(2);
    expect(file_get_contents($s['env']))->toBe($original);

    $p = vyEnvSet($s, ['secret', 'VAPID_PRIVATE_KEY'], $pair['privateKey']."\n");
    expect($p->getExitCode())->toBe(0, $p->getErrorOutput())
        ->and($p->getOutput())->not->toContain($pair['privateKey'])
        ->and(vyEnvSet($s, ['set', 'VAPID_PUBLIC_KEY', $pair['publicKey']])->getExitCode())->toBe(0)
        ->and(vyEnvSet($s, ['set', 'VAPID_SUBJECT', 'https://vyrobel.com'])->getExitCode())->toBe(0);

    $env = Dotenv\Dotenv::parse((string) file_get_contents($s['env']));
    expect($env['VAPID_PRIVATE_KEY'])->toBe($pair['privateKey'])
        ->and($env['VAPID_PUBLIC_KEY'])->toBe($pair['publicKey'])
        ->and($env['VAPID_SUBJECT'])->toBe('https://vyrobel.com')
        ->and($env['DB_PASSWORD'])->toBe('quoted value with spaces');   // nothing else moved
});

it('Release 2 · B: ops/secrets.sh offers push-keys, which makes the pair on the server and never asks him to type it', function () {
    $usage = new Process(['bash', base_path('ops/secrets.sh')]);
    $usage->run();
    expect($usage->getExitCode())->toBe(2)->and($usage->getOutput())->toContain('push-keys');

    $script = (string) file_get_contents(base_path('ops/secrets.sh'));
    $step = substr($script, (int) strpos($script, "\npush-keys)"), 1600);
    expect($step)->toContain('artisan push:keys --pipe |')
        ->toContain('secret VAPID_PRIVATE_KEY')            // the private key into the tool on standard input …
        ->toContain('set VAPID_PUBLIC_KEY')
        ->toContain('go_live')
        ->toContain('push:check')
        ->not->toContain('ask_secret')                      // … made there: nothing for him to type
        ->not->toMatch('/(echo|say)[^\n]*\$\{?\\\\?\$?\{?priv/');   // and never printed

    $noTty = new Process(['bash', base_path('ops/secrets.sh'), 'push-keys']);
    $noTty->run();
    expect($noTty->getExitCode())->not->toBe(0)->and($noTty->getErrorOutput())->toContain('run this yourself, in Terminal');
});

it('ops/secrets.sh asks its yes/no question again when the answer is unclear — and only a clear yes is a yes', function () {
    // 2026-12-10: his "y" reached the script with an invisible character beside it, was read as "no", and the step ended there.
    $script = (string) file_get_contents(base_path('ops/secrets.sh'));
    expect(preg_match('/^confirm\(\) \{.*?^\}$/ms', $script, $m))->toBe(1);

    $answer = function (string $typed) use ($m): string {
        $p = new Process(['bash', '-c', "set -euo pipefail\nsay() { echo \"  \$*\"; }\n{$m[0]}\nif confirm 'Sure?'; then echo =YES; else echo =NO; fi"]);
        $p->setInput($typed)->setTimeout(10)->mustRun();

        return $p->getOutput();
    };

    foreach (["y\n", "Y\n", "y \n", "yes\n", "Yes\n"] as $yes) {
        expect($answer($yes))->toContain('=YES')->not->toContain('not a plain');
    }
    foreach (["\n", "n\n", "N\n", "no\n", ''] as $no) {
        expect($answer($no))->toContain('=NO')->not->toContain('not a plain');
    }
    foreach (["y\u{00A0}", "y\e[C", "y\r", 'yep', 'ny'] as $unclear) {
        expect($answer($unclear."\ny\n"))->toContain('not a plain y or n')->toContain('=YES')    // asked again, then answered
            ->and($answer($unclear."\nn\n"))->toContain('=NO')
            ->and($answer($unclear."\n"))->toContain('=NO');                                     // never a yes by itself
    }
});

// ── Release 2 · C — Channex (`ops/secrets.sh channex`) ─────────────────────────────────────────────────────────────────────────

it('⚠️⚠️ Release 2 · C: the Channex key arrives on standard input only, in its shape; the address is one of Channex\'s two', function () {
    $s = vyEnvSandbox();
    $original = (string) file_get_contents($s['env']);
    $key = 'chx_'.str_repeat('a1B2', 8);

    foreach (['short', 'has spaces in it and more', str_repeat('k', 300)] as $wrong) {
        $p = vyEnvSet($s, ['secret', 'CHANNEX_API_KEY'], $wrong."\n");
        expect($p->getExitCode())->toBe(1)->and($p->getErrorOutput())->toContain('not in the shape of a Channex API key');
    }
    expect(vyEnvSet($s, ['set', 'CHANNEX_API_KEY', $key])->getExitCode())->toBe(2)                       // never from an argument
        ->and(vyEnvSet($s, ['set', 'CHANNEX_BASE_URL', 'https://evil.example/api/v1'])->getExitCode())->toBe(2)
        ->and(vyEnvSet($s, ['set', 'CHANNEX_BASE_URL', 'http://staging.channex.io/api/v1'])->getExitCode())->toBe(2);
    expect(file_get_contents($s['env']))->toBe($original);

    $p = vyEnvSet($s, ['secret', 'CHANNEX_API_KEY'], $key."\n");
    expect($p->getExitCode())->toBe(0, $p->getErrorOutput())
        ->and($p->getOutput())->not->toContain($key)
        ->and(vyEnvSet($s, ['set', 'CHANNEX_BASE_URL', 'https://staging.channex.io/api/v1'])->getExitCode())->toBe(0);

    $env = Dotenv\Dotenv::parse((string) file_get_contents($s['env']));
    expect($env['CHANNEX_API_KEY'])->toBe($key)
        ->and($env['CHANNEX_BASE_URL'])->toBe('https://staging.channex.io/api/v1')
        ->and($env['DB_PASSWORD'])->toBe('quoted value with spaces');

    $script = (string) file_get_contents(base_path('ops/secrets.sh'));
    $step = substr($script, (int) strpos($script, "\nchannex)"), 1600);
    expect($step)->toContain('ask_secret "Channex API key"')->toContain('put_secret secret CHANNEX_API_KEY')
        ->toContain('go_live')->toContain('channex:check');
});
