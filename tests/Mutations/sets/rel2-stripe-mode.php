<?php

declare(strict_types=1);

// Release 2 · A1 + A2 (2026-12-08 — his answer "Server settings + one command"): two Stripe key sets and one switch, STRIPE_MODE;
// the real client refused unless every key belongs to the mode, live only in production and only after STRIPE_LIVE_CONFIRMED;
// one Stripe Price per mode on each plan. Every mutation names the test that must go red; they are in StripeModeTest.

$t = 'tests/Feature/StripeModeTest.php';
$mode = 'app/Payments/Stripe/StripeMode.php';
$refuse = 'refuses the real client unless every key belongs to the mode';

return [
    ['id' => 'R2-MODE-M1', 'name' => 'A secret key of the other mode is accepted', 'file' => $mode,
        // the ACTIVE set's check in refusals() — setRefusals() (A10) has the same line for a named set; it has its own mutation (R2-TOOLS-M1)
        'old' => "config('services.stripe.secret'));\n        if (\$secret === '') {\n            \$reasons[] = \"There is no {\$mode}-mode secret key (STRIPE_{\$set}_SECRET).\";\n        } elseif (str_starts_with(\$secret, 'pk_') || self::ofKey(\$secret) !== \$mode) {",
        'new' => "config('services.stripe.secret'));\n        if (\$secret === '') {\n            \$reasons[] = \"There is no {\$mode}-mode secret key (STRIPE_{\$set}_SECRET).\";\n        } elseif (str_starts_with(\$secret, 'pk_')) {",
        'tests' => [['file' => $t, 'filter' => $refuse]]],
    ['id' => 'R2-MODE-M2', 'name' => 'A publishable key of the other mode is accepted', 'file' => $mode,
        'old' => "config('services.stripe.key'));\n        if (\$publishable !== '' && (! str_starts_with(\$publishable, 'pk_') || self::ofKey(\$publishable) !== \$mode)) {",
        'new' => "config('services.stripe.key'));\n        if (false) {",
        'tests' => [['file' => $t, 'filter' => $refuse], ['file' => $t, 'filter' => 'binds the fake client whenever the mode refuses']]],
    ['id' => 'R2-MODE-M3', 'name' => 'Live mode is allowed outside production', 'file' => $mode,
        'old' => "if (\$mode === self::LIVE && \$environment !== 'production') {\n            \$reasons[] = 'Live mode is refused outside production.';\n        }\n        if (\$mode === self::LIVE && ! (bool) config('services.stripe.live_confirmed'",
        'new' => "if (false) {\n            \$reasons[] = 'Live mode is refused outside production.';\n        }\n        if (\$mode === self::LIVE && ! (bool) config('services.stripe.live_confirmed'",
        'tests' => [['file' => $t, 'filter' => $refuse]]],
    ['id' => 'R2-MODE-M4', 'name' => 'Live mode goes ahead without STRIPE_LIVE_CONFIRMED', 'file' => $mode,
        'old' => "if (\$mode === self::LIVE && ! (bool) config('services.stripe.live_confirmed', false)) {",
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => $refuse]]],
    ['id' => 'R2-MODE-M5', 'name' => 'An unknown STRIPE_MODE is read as test', 'file' => $mode,
        'old' => 'return in_array($mode, [self::TEST, self::LIVE], true) ? $mode : null;',
        'new' => 'return in_array($mode, [self::TEST, self::LIVE], true) ? $mode : self::TEST;',
        'tests' => [['file' => $t, 'filter' => 'reads the mode and each key']]],
    ['id' => 'R2-MODE-M6', 'name' => 'The client binding ignores the mode\'s refusals', 'file' => 'app/Providers/AppServiceProvider.php',
        'old' => '$forceFake = $refusals !== [] || StripeSafetyGuard::forceFakeOutsideProduction(',
        'new' => '$forceFake = StripeSafetyGuard::forceFakeOutsideProduction(',
        'tests' => [['file' => $t, 'filter' => 'binds the fake client whenever the mode refuses']]],
    ['id' => 'R2-MODE-M7', 'name' => 'Every reader gets the test set, whatever STRIPE_MODE says', 'file' => 'config/services.php',
        'old' => "\$stripeActive = \$stripeSets[strtolower(trim((string) env('STRIPE_MODE', 'test'))) === 'live' ? 'live' : 'test'];",
        'new' => "\$stripeActive = \$stripeSets['test'];",
        'tests' => [['file' => $t, 'filter' => 'reads the old single-set names as the TEST set']]],
    ['id' => 'R2-MODE-M8', 'name' => 'A host with only the old STRIPE_SECRET loses its key', 'file' => 'config/services.php',
        'old' => "'secret' => env('STRIPE_TEST_SECRET', env('STRIPE_SECRET')),",
        'new' => "'secret' => env('STRIPE_TEST_SECRET'),",
        'tests' => [['file' => $t, 'filter' => 'reads the old single-set names as the TEST set']]],
    ['id' => 'R2-MODE-M9', 'name' => 'The payout engine says "live" over the fake client', 'file' => 'app/Payouts/PayoutEngineMode.php',
        'old' => "\$live = StripeMode::effective((string) app()->environment()) === StripeMode::LIVE\n            && StripeSafetyGuard::isLiveKey(",
        'new' => '$live = StripeSafetyGuard::isLiveKey(',
        'tests' => [['file' => $t, 'filter' => 'the payout engine never says']]],
    ['id' => 'R2-MODE-M10', 'name' => 'Every mode reads the test Price column', 'file' => 'app/Models/Plan.php',
        'old' => "return (\$mode ?? StripeMode::configured()) === StripeMode::LIVE ? 'stripe_price_id_live' : 'stripe_price_id';",
        'new' => "return 'stripe_price_id';",
        'tests' => [['file' => $t, 'filter' => 'keeps one Stripe Price id per mode'], ['file' => $t, 'filter' => 'names the bought plan']]],
    ['id' => 'R2-MODE-M11', 'name' => 'The checkout gate offers the live account the test Price', 'file' => 'app/Support/Billing/StripePriceWiring.php',
        'old' => "\$priceId = (string) (\$plan->stripePriceIdForMode() ?? '');",
        'new' => "\$priceId = (string) (\$plan->stripe_price_id ?? '');",
        'tests' => [['file' => $t, 'filter' => 'never offers the live account a test Price']]],
    ['id' => 'R2-MODE-M12', 'name' => 'A paid Price is matched in the test column in live mode', 'file' => 'app/Support/Billing/PurchasedPlan.php',
        'old' => '$matches = Plan::query()->where(Plan::priceColumnFor(), $priceId)->get();',
        'new' => "\$matches = Plan::query()->where('stripe_price_id', \$priceId)->get();",
        'tests' => [['file' => $t, 'filter' => 'names the bought plan']]],
    ['id' => 'R2-MODE-M13', 'name' => 'A plan with only a test Price is sellable in live mode', 'file' => 'app/Support/Billing/PlanIntegrity.php',
        'old' => "\$priceId = trim((string) (\$plan->stripePriceIdForMode() ?? ''));",
        'new' => "\$priceId = trim((string) (\$plan->stripe_price_id ?? ''));",
        'tests' => [['file' => $t, 'filter' => 'never offers the live account a test Price']]],
    ['id' => 'R2-MODE-M14', 'name' => 'A new subscriber\'s terms capture the test Price in live mode', 'file' => 'app/Support/Billing/PlanTerms.php',
        'old' => '            stripePriceId: $plan->stripePriceIdForMode(),',
        'new' => '            stripePriceId: $plan->stripe_price_id,',
        'tests' => [['file' => $t, 'filter' => 'keeps one Stripe Price id per mode']]],
    ['id' => 'R2-MODE-M15', 'name' => 'The admin Plans editor drops the live Price id', 'file' => 'app/Http/Controllers/Admin/PlanController.php',
        'old' => "            'stripe_price_id_live' => (\$v['stripe_price_id_live'] ?? '') !== '' ? (string) \$v['stripe_price_id_live'] : null,\n",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => 'saves the live Price id from the admin Plans editor']]],
];
