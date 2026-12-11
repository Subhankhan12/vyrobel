<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\Plan;

/**
 * The ONE derivation of an operator's subscription cost (Operator Billing exact-match #85) — REAL per-unit
 * pricing computed from the org's REAL active-unit count × the TIER's own per-unit rate.
 *
 * ⚠️ TIER-AWARE SINCE 2026-12-10 (VY-22). This read ONE catalogue-wide `config('billing.per_unit_minor')` (€9), so
 * the moment the two tiers carried different rates (his ruling: Essential €9, Pro €14) a Pro org's "switch to
 * yearly · save €X" was worked out at Essential's rate. The rate now comes from the tier's own `plans` row — the
 * row `Plan::chargeFor()` bills from — and a flat or missing row yields 0, never an invented rate.
 *
 * Tenant-scoped: `Unit` is BelongsToOrganization, so the active-unit count is the acting org's own.
 */
final class SubscriptionPricing
{
    /**
     * @param  string  $interval  'monthly'|'yearly'
     * @param  ?string  $tier  the tier code ('essential', 'pro'); null = the trial tier
     *
     * ⚠️ Every figure returned is PRE-TAX. Stripe Tax computes the customer's own tax at checkout.
     * @return array{units: int, per_unit_minor: int, net_minor: int, vat_minor: int, gross_minor: int, vat_pct: int, interval: string}
     */
    public static function current(string $interval = 'monthly', ?string $tier = null): array
    {
        $interval = $interval === 'yearly' ? 'yearly' : 'monthly';

        // ⚠️ THE ONE source, shared with the charge path (Plan::quantityFor) — the figure DISPLAYED here and
        // the quantity CHARGED to Stripe must be the same expression, or one of them lies (§N.8d, with money).
        $units = BillableUnits::count();

        $perUnit = self::unitRateMinor($tier, $interval);
        $net = $units * $perUnit;

        // ⚠️ BILLING PASS 2b — NO VAT HERE. Under Stripe Tax the rate belongs to the customer — €0 for an EU business
        // under reverse charge — so the honest figure is the pre-tax subtotal, matching `Plan::chargeFor()` exactly.
        // The keys stay (callers read them) but state plainly that no tax is known app-side.
        return [
            'units' => $units,
            'per_unit_minor' => $perUnit,
            'net_minor' => $net,
            'vat_minor' => 0,
            'gross_minor' => $net,
            'vat_pct' => 0,
            'interval' => $interval,
        ];
    }

    /** The whole-year saving of yearly vs 12× monthly on a tier (minor, pre-tax) — the real "save €X" figure. */
    public static function yearlySavingMinor(?string $tier = null): int
    {
        $monthly = self::current('monthly', $tier);
        $yearly = self::current('yearly', $tier);

        return max(0, $monthly['net_minor'] * 12 - $yearly['net_minor']);
    }

    /**
     * A tier's per-unit rate for an interval, read from its `plans` row (`{tier}_{interval}`).
     *
     * ⚠️ 0 for a flat plan or a missing row — a flat plan has no per-unit rate, and a rate that does not exist is not
     *    one to invent. Callers show the figure only where the plan is per-unit.
     */
    public static function unitRateMinor(?string $tier, string $interval = 'monthly'): int
    {
        $tier ??= (string) config('billing.trial_tier', 'pro');
        $plan = Plan::query()->where('code', $tier.'_'.($interval === 'yearly' ? 'yearly' : 'monthly'))->first();

        return $plan !== null && $plan->isPerUnit() ? (int) ($plan->unit_rate_minor ?? 0) : 0;
    }
}
