<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Payments\Stripe\StripeClientInterface;
use RuntimeException;

/**
 * Release 2 · A7 — a new subscription checkout is refused while the organisation's subscription is PAST DUE.
 *
 * ⚠️ Stripe keeps retrying the failed invoice of the subscription it already has. A second checkout would create a SECOND
 *    subscription beside it, and when either the retry or the new one goes through the customer pays twice for one workspace.
 *    The way back is to pay the open invoice of the subscription they have ({@see StripeClientInterface::openInvoiceUrl()}).
 */
class SubscriptionPastDueException extends RuntimeException
{
    public static function for(string $organizationId): self
    {
        return new self("Organisation {$organizationId} has a past-due subscription: pay its open invoice, never a second subscription.");
    }
}
