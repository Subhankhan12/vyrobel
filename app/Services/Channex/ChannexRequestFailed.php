<?php

declare(strict_types=1);

namespace App\Services\Channex;

use RuntimeException;

/**
 * Release 2 · C — Channex answered with an error. Names the call, the HTTP status and Channex's own short reason, never the request
 * body (an ARI push or a booking can carry a guest's booking details). A 429 is Channex's rate limit (10 ARI calls a minute per
 * property): the retry backbone tries again later.
 */
final class ChannexRequestFailed extends RuntimeException
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly int $status,
        string $reason,
    ) {
        parent::__construct(trim(sprintf('Channex refused %s %s (HTTP %d) %s', strtoupper($method), self::shape($path), $status, $reason)));
    }

    public function isAuthProblem(): bool
    {
        return in_array($this->status, [401, 403], true);
    }

    /** "/booking_revisions/abc/ack" → "/booking_revisions/…/ack": the kind of call, not the id. */
    private static function shape(string $path): string
    {
        return (string) preg_replace('#/[0-9a-f]{8}-[0-9a-f-]{27,}#i', '/…', $path);
    }
}
