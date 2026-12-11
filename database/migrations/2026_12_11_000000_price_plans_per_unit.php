<?php

declare(strict_types=1);

use App\Models\Subscription;
use App\Support\Billing\StripePriceSpec;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * VY-22 — HIS RULING OF 2026-12-10: both tiers are priced PER UNIT. Essential €9 and Pro €14 per unit a month; a year
 * costs ten months (€90 / €140 per unit). docs/memory/briefs/PRICE-AND-TEAM-LIMIT-2026-12-10.md holds his answer.
 *
 * ⚠️ DATA ONLY, AND ONLY ROWS STILL AT THE SHIPPED FLAT PRICES. Each of the four catalogue rows is changed only while it
 *    still holds exactly the price `BillingPlanSeeder` shipped (flat 4900 / 49000 / 9900 / 99000). A row someone edited
 *    in the admin panel is left alone and logged: an edit is a decision, and a migration must not undo one silently.
 *
 * ⚠️ THE STRIPE PRICE IDS ARE NOT TOUCHED. No live Price exists yet (F5); `stripe:setup` creates the per-unit Prices from
 *    these rows ({@see StripePriceSpec}), and `stripe:preflight` refuses a Price that does not match.
 *
 * ⚠️ TRIALS PICK UP THE NEW TERMS; NOBODY WHO HAS PAID DOES. A subscription captures its plan's terms when it is created,
 *    so every trial captured the old flat price — a price nobody agreed to, because nothing has been paid. Only rows that
 *    are `trialing`, have NO Stripe subscription, and still carry the old flat capture of one of these four plans are
 *    re-captured. A paid subscription keeps the terms it agreed to (the founder's "new subscriptions only" ruling).
 *    On 2026-12-10 production held 15 subscriptions, all trialing, all internal (V).
 *
 * ⚠️ THE PROTECTED ORGANISATIONS ARE NOT TOUCHED (RULES Part 1: never act on `Vyrobel Internal` or `Vyrobel Test Workspace`).
 *    Their trials — and any organisation carrying a lifecycle lock (the baseline tenant, an org locked `confirm`) — keep the
 *    capture they have. Nothing is lost by it: the first Stripe subscription re-captures the plan's terms
 *    ({@see Subscription::becomesPaid()}), so they are billed per unit the day they subscribe.
 */
return new class extends Migration
{
    /** Never acted on by a session (RULES Part 1, "Data and organisations"). */
    private const PROTECTED_NAMES = ['Vyrobel Internal', 'Vyrobel Test Workspace'];

    /** code => [old flat price, new per-unit rate] */
    private const RULED = [
        'essential_monthly' => [4900, 900],
        'essential_yearly' => [49000, 9000],
        'pro_monthly' => [9900, 1400],
        'pro_yearly' => [99000, 14000],
    ];

    public function up(): void
    {
        $now = now();
        $baseline = (string) config('security.baseline_tenant_guard', '');
        $protected = DB::table('organizations')
            ->where(fn ($q) => $q->whereIn('name', self::PROTECTED_NAMES)->orWhereNotNull('lifecycle_lock')
                ->when($baseline !== '', fn ($q) => $q->orWhere('id', $baseline)))
            ->pluck('id')->all();

        foreach (self::RULED as $code => [$oldFlat, $rate]) {
            $plan = DB::table('plans')->where('code', $code)->whereNull('deleted_at')->first();

            if ($plan === null) {
                continue;   // a database without this plan (a fresh one, before the seeder) — the seeder writes it per unit
            }

            $shippedFlat = ($plan->pricing_type ?? 'flat') === 'flat' && (int) $plan->price_minor === $oldFlat;

            if (! $shippedFlat) {
                if (! (($plan->pricing_type ?? null) === 'per_unit' && (int) ($plan->unit_rate_minor ?? 0) === $rate)) {
                    Log::warning('VY-22: a plan is not at its shipped flat price — left as it is', ['plan' => $code]);
                }

                continue;
            }

            DB::table('plans')->where('id', $plan->id)->update([
                'pricing_type' => 'per_unit',
                'price_minor' => 0,
                'unit_rate_minor' => $rate,
                'updated_at' => $now,
            ]);

            DB::table('subscriptions')
                ->where('plan_id', $plan->id)
                ->where('status', 'trialing')
                ->where(fn ($q) => $q->whereNull('stripe_subscription_id')->orWhere('stripe_subscription_id', ''))
                ->where('terms_pricing_type', 'flat')
                ->where('terms_price_minor', $oldFlat)
                ->whereNotIn('organization_id', $protected)
                ->update([
                    'terms_pricing_type' => 'per_unit',
                    'terms_price_minor' => 0,
                    'terms_unit_rate_minor' => $rate,
                    'terms_captured_at' => $now,
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        foreach (self::RULED as $code => [$oldFlat, $rate]) {
            $plan = DB::table('plans')->where('code', $code)->whereNull('deleted_at')
                ->where('pricing_type', 'per_unit')->where('unit_rate_minor', $rate)->first();

            if ($plan === null) {
                continue;
            }

            DB::table('plans')->where('id', $plan->id)->update([
                'pricing_type' => 'flat', 'price_minor' => $oldFlat, 'unit_rate_minor' => null, 'updated_at' => now(),
            ]);

            DB::table('subscriptions')->where('plan_id', $plan->id)->where('status', 'trialing')
                ->where(fn ($q) => $q->whereNull('stripe_subscription_id')->orWhere('stripe_subscription_id', ''))
                ->where('terms_pricing_type', 'per_unit')->where('terms_unit_rate_minor', $rate)
                ->update(['terms_pricing_type' => 'flat', 'terms_price_minor' => $oldFlat, 'terms_unit_rate_minor' => null, 'updated_at' => now()]);
        }
    }
};
