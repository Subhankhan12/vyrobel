<?php

declare(strict_types=1);

namespace App\Services\Channex;

use App\Support\Channex\ChannexConfig;
use RuntimeException;

/**
 * Release 2 · C — Channex is not set up ({@see ChannexConfig::problems()}), so nothing was sent. The message names the SETTINGS that
 * are missing or wrong, never a value.
 */
final class ChannexNotSetUp extends RuntimeException
{
    /** @param list<string> $problems */
    public function __construct(array $problems)
    {
        parent::__construct('Channex is not set up ('.implode('; ', $problems).') — nothing was sent.');
    }
}
