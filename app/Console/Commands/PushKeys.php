<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Push\WebPushConfig;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;

/**
 * Release 2 · B — MAKES the site's web-push key pair (VAPID), for `ops/secrets.sh push-keys` alone.
 *
 * ⚠️⚠️ HARD RULE 1: the private key is a secret, so this command writes the pair into a PIPE and nowhere else — never to a terminal,
 *    never to a file, never to a log. On the server, ops/secrets.sh runs it as
 *        php artisan push:keys --pipe | { read public; read private; <the private key into env-set.php on STANDARD INPUT>; … }
 *    so the private key goes from this process to the .env tool without leaving the server and without being seen. Run in a
 *    terminal, it refuses; without --pipe, it refuses.
 * ⚠️ It refuses when a complete pair is already set: a new pair makes every device that has push on stop receiving (their
 *    subscriptions were made with the old public key). Replacing a pair is not built — it is recorded in OPEN.md.
 *
 * Output: line 1 the public key, line 2 the private key (base64url, the form web push uses).
 */
class PushKeys extends Command
{
    protected $signature = 'push:keys {--pipe : write the pair into a pipe (required)}';

    protected $description = 'Make the web-push key pair — into a pipe only (ops/secrets.sh push-keys)';

    public function handle(): int
    {
        if (! (bool) $this->option('pipe')) {
            $this->refuse('push:keys writes a private key, so only into a pipe: run `ops/secrets.sh push-keys` (it does this on the server).');

            return self::FAILURE;
        }
        // the destination itself: a terminal refuses; a pipe (the server) or a buffer (Artisan::call) does not
        $destination = $this->output->getOutput();
        if ($destination instanceof StreamOutput && stream_isatty($destination->getStream())) {
            $this->refuse('push:keys refuses to write a private key to a terminal — nothing was made.');

            return self::FAILURE;
        }
        if (WebPushConfig::ready()) {
            $this->refuse('A web-push key pair is already set. A new one would stop push on every device that has it on — nothing was made.');

            return self::FAILURE;
        }

        $pair = VAPID::createVapidKeys();
        // through the command's own output: on the server that is the pipe; under Artisan::call (a test) it is a buffer
        $this->output->write($pair['publicKey']."\n".$pair['privateKey']."\n", false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    /** A refusal goes to STANDARD ERROR: standard output is the pipe, and a refusal must not be read as a key. */
    private function refuse(string $message): void
    {
        $destination = $this->output->getOutput();
        ($destination instanceof ConsoleOutputInterface ? $destination->getErrorOutput() : $destination)->writeln('<error>'.$message.'</error>');
    }
}
