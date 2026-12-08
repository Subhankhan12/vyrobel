<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

/**
 * Release 2 · A10 — gives the {@see StripeAccountSetup} for ONE named key set. The real one ({@see RealStripeAccountSetupResolver})
 * refuses — throws {@see StripeSetupRefusedException} naming the setting, never its value — when {@see StripeMode::setRefusals()}
 * says that set may not be used, and never speaks to Stripe from a test.
 */
interface StripeAccountSetupResolver
{
    /** @throws StripeSetupRefusedException */
    public function for(string $mode): StripeAccountSetup;
}
