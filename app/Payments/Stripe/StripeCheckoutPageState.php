<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

/**
 * Release 2 · A9 — what Stripe says NOW about a payment-mode Checkout page, read on demand (the hourly reconciliation). Each field
 * is Stripe's own: `status` open | complete | expired; `paymentStatus` paid | unpaid | no_payment_required; the PaymentIntent the
 * page created (none until the guest paid); the amount and currency it took; its live/test mode. Null where Stripe said nothing.
 */
final class StripeCheckoutPageState
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $status,
        public readonly ?string $paymentStatus,
        public readonly ?string $paymentIntentId,
        public readonly ?int $amountTotal,
        public readonly ?string $currency,
        public readonly ?bool $livemode,
    ) {}
}
