<?php

declare(strict_types=1);

namespace App\Exceptions\Folio;

use App\Services\FolioService;
use RuntimeException;

/**
 * Release 2 · A4 (2026-12-08) — thrown by {@see FolioService::settlePayment()} when Stripe reports a payment as succeeded for
 * a different amount or currency than the pending payment it settles. Nothing was settled: the payment stays `pending`, is
 * marked `confirmation_mismatch_at`, and the audit row and domain event are already written when this is thrown.
 *
 * The webhook receivers catch it AFTER the delivery's row is recorded `failed` with this message, and answer 202 — a 5xx
 * would make Stripe retry the same disagreement for days. The message names amounts and currencies only, never card data.
 */
class PaymentConfirmationMismatchException extends RuntimeException
{
    public static function for(string $paymentId, int $expectedMinor, string $expectedCurrency, ?int $statedMinor, ?string $statedCurrency): self
    {
        return new self(sprintf(
            'Stripe confirmed payment %s for %s %s, but %s %s was expected — it is NOT counted as paid; settle it by hand',
            $paymentId,
            $statedMinor === null ? '(no amount)' : (string) $statedMinor,
            $statedCurrency === null ? '(no currency)' : strtoupper($statedCurrency),
            (string) $expectedMinor,
            strtoupper($expectedCurrency),
        ));
    }

    /** Release 2 · A6 — Stripe's event names a PaymentIntent other than the one this payment is already tied to. */
    public static function otherIntent(string $paymentId, string $statedIntent): self
    {
        return new self(sprintf(
            'Stripe reported PaymentIntent %s for payment %s, which is already tied to another — it is NOT counted as paid; check it by hand',
            $statedIntent,
            $paymentId,
        ));
    }
}
