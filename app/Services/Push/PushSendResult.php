<?php

declare(strict_types=1);

namespace App\Services\Push;

/**
 * Release 2 · B — what one push to one device did. `gone` = the push service says the device no longer takes pushes (HTTP 404 or
 * 410 — the person switched it off in the browser, or the browser dropped it): the row is removed. `failure` is safe to store and
 * show — an HTTP status or the kind of error, never a message (a message can repeat the address it was sent to).
 */
final class PushSendResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly bool $gone = false,
        public readonly ?string $failure = null,
    ) {}
}
