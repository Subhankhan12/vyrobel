<?php

declare(strict_types=1);

/*
 * Vyrobel subscription billing (Phase 7b) — the SaaS revenue model: Vyrobel bills the OPERATOR.
 *
 * ⚠️ THE PRICES ARE RULED (2026-12-10): per unit, Essential €9 and Pro €14 a month, a year = 10 months. The trial
 * length, tier names and feature splits are still defaults he may change. `BillingPlanSeeder` materialises these into the real `plans`
 * + `plan_features` tables (one plan row per tier × interval).
 *
 * ⚠️ THE LIVE CHARGE IS ACCOUNT-GATED. Taking real money needs live Stripe Billing (Subhan's to obtain), so
 * `subscriptions.stripe_subscription_id` stays null and no charge is computed/taken here — the same honest
 * deferral as the guest card charge + the owner payout rail. The trial + state + gating below are REAL.
 */

return [
    // The free-trial length. A newly-provisioned org (Phase 7a) starts trialing for this many days from its
    // creation timestamp; the remaining days are DERIVED from that timestamp, never a stored countdown.
    'trial_days' => 14,

    // The tier whose features the trial grants (full access to evaluate everything).
    'trial_tier' => 'pro',

    'default_currency' => 'EUR',

    // Per-unit subscription pricing (Operator Billing exact-match #85) — the subscription is billed PER
    // active unit on the rack: the org's REAL active-unit count × its tier's rate, tax added by Stripe Tax at
    // checkout. No real charge is taken until the live-Stripe flip.
    /*
     * ⚠️ HOW VAT REACHES STRIPE ON A PER-UNIT PLAN — UNSET ON PURPOSE (BILLING PASS 2).
     *
     * The checkout sends `price` + `quantity` and nothing about tax, while a per-unit plan's engine total is
     * units × rate + VAT. So with a €9 Price and 8 units Stripe takes €72.00 where the page says €88.56 — a
     * silent €16.56/month under-charge. There are two honest fixes and they are NOT equivalent:
     *
     *   'inclusive' — the Stripe Price is created VAT-INCLUSIVE (€11.07/unit at 23%), matching the flat tiers'
     *                 convention. Simplest; the merchant accounts for the VAT inside the price.
     *   'exclusive' — the Price stays €9 and Stripe Tax adds VAT per customer. Handles cross-border and EU
     *                 B2B reverse-charge properly, but requires Stripe Tax to be configured and the checkout
     *                 to enable automatic_tax (NOT yet wired — a further build).
     *
     * ⚠️ Left null deliberately: choosing has compliance consequences, so it is the founder's call. Until it is
     * set, StripePriceWiring REFUSES to bill a per-unit plan in production rather than under-charge silently.
     */
    // ⚠️ RULED (billing pass 2b): per-unit Prices are EXCLUSIVE of tax and Stripe Tax computes it per
    // customer — the correct answer for cross-border and for EU B2B reverse charge (€0). Flat tiers are
    // VAT-inclusive and unaffected. Overridable per environment, but this is the shipped decision, not a guess.
    'stripe_tax_behavior' => env('STRIPE_TAX_BEHAVIOR', 'exclusive'),

    // ⚠️ RULED 2026-12-10 (his answer, docs/memory/briefs/PRICE-AND-TEAM-LIMIT-2026-12-10.md): both tiers are PER UNIT —
    //    Essential €9 and Pro €14 per unit per month, a year costs 10 months (€90 / €140 per unit). The rates live on each
    //    tier below (`unit_rates_minor`) and on the `plans` rows; there is no single per-unit price for the whole catalogue.
    'prices_ruled' => true,

    /*
     * The tiers. `features` are keyed capabilities: `enabled` (boolean gate) and/or `limit` (int, null =
     * unlimited). The Paywall/Checkout read these for display; the SG3 feature-gate reads the org's plan's
     * `plan_features` rows (seeded from here) — so a tier difference like `channels` (Pro-only) is a REAL gate.
     */
    'tiers' => [
        'essential' => [
            'name' => 'Essential',
            'blurb' => 'For a single property finding its feet.',
            // ⚠️ PER UNIT (ruled 2026-12-10): €9 per unit a month · €90 per unit a year (10 months)
            'pricing_type' => 'per_unit',
            'unit_rates_minor' => ['monthly' => 900, 'yearly' => 9000],
            // The Stripe Price ids (test-mode → live). Subhan sets these from the Stripe dashboard per
            // tier×interval; null defaults to a fake placeholder so the app flows end-to-end on the fake client.
            'stripe_prices' => ['monthly' => env('STRIPE_PRICE_ESSENTIAL_MONTHLY'), 'yearly' => env('STRIPE_PRICE_ESSENTIAL_YEARLY')],
            // Release 2 · A2: the LIVE account's Prices (a Price exists in one mode only)
            'stripe_prices_live' => ['monthly' => env('STRIPE_LIVE_PRICE_ESSENTIAL_MONTHLY'), 'yearly' => env('STRIPE_LIVE_PRICE_ESSENTIAL_YEARLY')],
            'features' => [
                'analytics' => ['label' => 'Insights & reports', 'enabled' => true],
                'channels' => ['label' => 'Channel manager', 'enabled' => false],   // Pro-only (a real tier gate)
                'team' => ['label' => 'Team members', 'enabled' => true, 'limit' => 5],
            ],
        ],
        'pro' => [
            'name' => 'Pro',
            'blurb' => 'For a growing portfolio across properties.',
            // ⚠️ PER UNIT (ruled 2026-12-10): €14 per unit a month · €140 per unit a year (10 months)
            'pricing_type' => 'per_unit',
            'unit_rates_minor' => ['monthly' => 1400, 'yearly' => 14000],
            'stripe_prices' => ['monthly' => env('STRIPE_PRICE_PRO_MONTHLY'), 'yearly' => env('STRIPE_PRICE_PRO_YEARLY')],
            'stripe_prices_live' => ['monthly' => env('STRIPE_LIVE_PRICE_PRO_MONTHLY'), 'yearly' => env('STRIPE_LIVE_PRICE_PRO_YEARLY')],
            'features' => [
                'analytics' => ['label' => 'Insights & reports', 'enabled' => true],
                'channels' => ['label' => 'Channel manager', 'enabled' => true],
                'team' => ['label' => 'Team members', 'enabled' => true, 'limit' => null],   // unlimited
            ],
        ],
    ],
];
