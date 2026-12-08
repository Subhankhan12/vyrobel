<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use RuntimeException;

/** Release 2 · A10 — a key set that may not be used to speak to Stripe. The message names a SETTING, never its value. */
final class StripeSetupRefusedException extends RuntimeException {}
