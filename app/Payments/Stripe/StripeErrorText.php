<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * Release 2 · A10 — a Stripe failure in words that are safe to print: the kind of error, the HTTP status and Stripe's error code.
 * ⚠️ NEVER the message: Stripe's "Invalid API Key provided: sk_test_…" repeats part of the key (hard rule 1).
 */
final class StripeErrorText
{
    public static function of(Throwable $e): string
    {
        $parts = [class_basename($e)];
        if ($e instanceof ApiErrorException) {
            if ($e->getHttpStatus() !== null) {
                $parts[] = 'HTTP '.$e->getHttpStatus();
            }
            if (is_string($e->getStripeCode()) && $e->getStripeCode() !== '') {
                $parts[] = 'code '.$e->getStripeCode();
            }
        }

        return implode(', ', $parts);
    }
}
