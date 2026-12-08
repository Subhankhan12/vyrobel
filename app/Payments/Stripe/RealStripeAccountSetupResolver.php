<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use Stripe\StripeClient as StripeSdk;

/**
 * Release 2 · A10 — the real {@see StripeAccountSetupResolver}: the SDK with the NAMED set's secret key, once
 * {@see StripeMode::setRefusals()} has nothing against it (a missing key, a key of the other mode, live outside production).
 * ⚠️ It never speaks to Stripe from a test, whatever keys the test environment holds: tests bind {@see FakeStripeAccountSetup}.
 * ⚠️ It does not look at STRIPE_FAKE: the preflight and the setup exist to work on a key set BEFORE the site is switched to it.
 */
final class RealStripeAccountSetupResolver implements StripeAccountSetupResolver
{
    public function for(string $mode): StripeAccountSetup
    {
        if (app()->runningUnitTests()) {
            throw new StripeSetupRefusedException('The real Stripe is never asked from a test — bind FakeStripeAccountSetup.');
        }

        $refusals = StripeMode::setRefusals($mode, (string) app()->environment());
        if ($refusals !== []) {
            throw new StripeSetupRefusedException(implode(' ', $refusals));
        }

        return new RealStripeAccountSetup(new StripeSdk(['api_key' => trim((string) config("services.stripe.{$mode}.secret"))]));
    }
}
