<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\Plan;
use App\Support\Marketing\MarketingPricing;

/**
 * Release 2 · A10 — THE Stripe Price a plan must be charged against, in ONE place: `stripe:setup` creates it from this and
 * `stripe:preflight` checks the Price a plan names against this. docs/BILLING-STRIPE-PRICES.md used to end on "confirm in the
 * dashboard that each Price's amount, interval and tax behaviour match" — the one step no test could perform. This is that step.
 *
 *   · amount   — a flat plan's `price_minor`; a per-unit plan's `unit_rate_minor` (Stripe multiplies by the quantity sent)
 *   · currency — the plan's, lower-case as Stripe writes it
 *   · renewal  — every month or every year (licensed, never metered; one price per unit, never tiered)
 *   · tax      — `exclusive` only where Stripe Tax adds the tax ({@see StripePriceWiring::usesStripeTax()}); otherwise
 *                `inclusive` (a flat price is VAT-inclusive and final, by his ruling)
 *
 * The lookup key carries every one of those, so a changed price is a NEW key: `stripe:setup` never reuses a Price whose terms
 * differ, and Stripe Prices cannot be edited.
 */
final class StripePriceSpec
{
    /**
     * @return array{product_id: string, product_name: string, unit_amount: int, currency: string, interval: string, tax_behavior: string, lookup_key: string}
     */
    public static function for(Plan $plan): array
    {
        $amount = $plan->isPerUnit() ? (int) ($plan->unit_rate_minor ?? 0) : (int) $plan->price_minor;
        $currency = strtolower((string) $plan->currency);
        $interval = $plan->interval === 'yearly' ? 'year' : 'month';
        $tax = StripePriceWiring::usesStripeTax($plan) ? 'exclusive' : 'inclusive';
        $tier = MarketingPricing::tierKey((string) $plan->code);

        return [
            'product_id' => 'vyrobel_'.self::slug($tier),
            'product_name' => 'Vyrobel '.$plan->name,
            'unit_amount' => $amount,
            'currency' => $currency,
            'interval' => $interval,
            'tax_behavior' => $tax,
            'lookup_key' => implode('_', ['vyrobel', self::slug((string) $plan->code), $amount, $currency, $interval, $tax]),
        ];
    }

    /**
     * What is wrong with a Price for this plan, in plain words — an empty list means it charges what the plan shows.
     *
     * @param  array{active: bool, livemode: bool, currency: ?string, unit_amount: ?int, interval: ?string, interval_count: ?int, usage_type: ?string, billing_scheme: ?string, tax_behavior: ?string}  $price
     * @return list<string>
     */
    public static function problems(Plan $plan, array $price, string $mode): array
    {
        $want = self::for($plan);
        $problems = [];

        if (! $price['active']) {
            $problems[] = 'it is archived in Stripe';
        }
        if ($price['livemode'] !== ($mode === 'live')) {
            $problems[] = 'it belongs to the other Stripe mode';
        }
        if ($price['currency'] !== $want['currency'] || $price['unit_amount'] !== $want['unit_amount']) {
            $problems[] = sprintf('it charges %s %s, the plan shows %s %s',
                strtoupper((string) $price['currency']), self::major($price['unit_amount']),
                strtoupper($want['currency']), self::major($want['unit_amount']));
        }
        if ($price['interval'] !== $want['interval'] || $price['interval_count'] !== 1) {
            $problems[] = sprintf('it renews every %s %s, the plan every %s',
                $price['interval_count'] ?? '?', $price['interval'] ?? '(no interval — not a recurring price)', $want['interval']);
        }
        if ($price['usage_type'] !== 'licensed') {
            $problems[] = 'it is a metered price';
        }
        if ($price['billing_scheme'] !== 'per_unit') {
            $problems[] = 'it is a tiered price';
        }
        // ⚠️ where Stripe Tax adds the tax the Price MUST be exclusive (anything else charges the wrong amount); a VAT-inclusive
        //    price is never exclusive ("unspecified" charges the same here: Stripe Tax is not asked for on it)
        $tax = $price['tax_behavior'];
        if ($want['tax_behavior'] === 'exclusive' ? $tax !== 'exclusive' : $tax === 'exclusive') {
            $problems[] = sprintf('its tax behaviour is %s, the plan needs %s', $tax ?? '(none)', $want['tax_behavior']);
        }

        return $problems;
    }

    private static function slug(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($value)), '_');
    }

    private static function major(?int $minor): string
    {
        return $minor === null ? '(no amount)' : number_format($minor / 100, 2, '.', '');
    }
}
