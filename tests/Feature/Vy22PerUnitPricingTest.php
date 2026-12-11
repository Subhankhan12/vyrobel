<?php

declare(strict_types=1);

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\BillingService;
use App\Support\Billing\BillableUnits;
use App\Support\Billing\SubscriptionPricing;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * VY-22 — HIS RULING OF 2026-12-10: both tiers are priced PER UNIT, Essential €9 and Pro €14 a unit a month, and a year
 * costs ten months (docs/memory/briefs/PRICE-AND-TEAM-LIMIT-2026-12-10.md).
 *
 * What is pinned here: the migration that moves production's four rows (and only rows still at the shipped flat price),
 * the trials that pick the new terms up (and the paid subscriptions that do not), the first payment re-capturing the
 * terms, the tier's own rate on the billing page, and the checkout summary that equals what Stripe is sent.
 */
uses(DatabaseTransactions::class);

function vy22Migration(): object
{
    return require database_path('migrations/2026_12_11_000000_price_plans_per_unit.php');
}

/** The four shipped rows put back to their pre-ruling FLAT prices — the state production was in on 2026-12-10. */
function vy22FlatCatalogue(): void
{
    app(BillingService::class)->ensurePlans();

    foreach (['essential_monthly' => 4900, 'essential_yearly' => 49000, 'pro_monthly' => 9900, 'pro_yearly' => 99000] as $code => $price) {
        Plan::query()->where('code', $code)->update(['pricing_type' => Plan::PRICING_FLAT, 'price_minor' => $price, 'unit_rate_minor' => null]);
    }
}

/** A subscription row as it stands with an OLD flat capture, written straight to the table (no model hooks). */
function vy22Subscription(string $orgId, string $planCode, string $status, ?string $stripeId, int $capturedFlat): string
{
    $id = (string) Str::ulid();
    DB::table('subscriptions')->insert([
        'id' => $id, 'organization_id' => $orgId,
        'plan_id' => Plan::query()->where('code', $planCode)->value('id'),
        'status' => $status, 'stripe_subscription_id' => $stripeId,
        'terms_pricing_type' => Plan::PRICING_FLAT, 'terms_price_minor' => $capturedFlat, 'terms_unit_rate_minor' => null,
        'terms_currency' => 'EUR', 'terms_captured_at' => now()->subMonth(),
        'created_at' => now()->subMonth(), 'updated_at' => now()->subMonth(),
    ]);

    return $id;
}

it('⚠️ VY-22 — the migration moves each shipped flat row to its ruled per-unit rate', function () {
    vy22FlatCatalogue();

    vy22Migration()->up();

    foreach (['essential_monthly' => 900, 'essential_yearly' => 9000, 'pro_monthly' => 1400, 'pro_yearly' => 14000] as $code => $rate) {
        $plan = Plan::query()->where('code', $code)->firstOrFail();
        expect($plan->pricing_type)->toBe(Plan::PRICING_PER_UNIT)
            ->and($plan->unit_rate_minor)->toBe($rate)
            ->and($plan->price_minor)->toBe(0);
    }
});

it('⚠️ VY-22 — the migration leaves a row someone EDITED in the admin panel exactly as it is', function () {
    vy22FlatCatalogue();
    Plan::query()->where('code', 'pro_monthly')->update(['price_minor' => 12900]);   // a founder's edit, not the shipped price

    vy22Migration()->up();

    $pro = Plan::query()->where('code', 'pro_monthly')->firstOrFail();
    expect($pro->pricing_type)->toBe(Plan::PRICING_FLAT)->and($pro->price_minor)->toBe(12900);
    // …while an untouched row still moved, so the run was not a no-op
    expect(Plan::query()->where('code', 'essential_monthly')->value('unit_rate_minor'))->toBe(900);
});

it('⚠️⚠️ VY-22 — a TRIAL picks up the new terms; a subscription that has PAID keeps the terms it agreed to', function () {
    vy22FlatCatalogue();
    $org = newDemoOrg();

    $trial = vy22Subscription((string) $org->id, 'pro_monthly', 'trialing', null, 9900);
    $paid = vy22Subscription((string) $org->id, 'pro_monthly', 'active', 'sub_paid_'.Str::random(6), 9900);
    $trialPaidInStripe = vy22Subscription((string) $org->id, 'essential_monthly', 'trialing', 'sub_t_'.Str::random(6), 4900);
    // ACTIVE with no Stripe id — how the demo organisation stands (activated by hand); only the status filter decides it
    $activeByHand = vy22Subscription((string) $org->id, 'essential_monthly', 'active', null, 4900);

    vy22Migration()->up();

    $t = DB::table('subscriptions')->where('id', $trial)->first();
    expect($t->terms_pricing_type)->toBe(Plan::PRICING_PER_UNIT)->and((int) $t->terms_unit_rate_minor)->toBe(1400);

    // ⚠️ the founder's "existing subscribers keep their terms" — anything with a Stripe subscription has agreed to a price
    foreach ([$paid => 9900, $trialPaidInStripe => 4900, $activeByHand => 4900] as $id => $flat) {
        $row = DB::table('subscriptions')->where('id', $id)->first();
        expect($row->terms_pricing_type)->toBe(Plan::PRICING_FLAT)->and((int) $row->terms_price_minor)->toBe($flat);
    }
});

it('⚠️⚠️ VY-22 — the migration never acts on a PROTECTED organisation: its trial keeps the capture it has', function () {
    vy22FlatCatalogue();
    $internal = newDemoOrg();
    DB::table('organizations')->where('id', $internal->id)->update(['name' => 'Vyrobel Internal']);
    $workspace = newDemoOrg();
    DB::table('organizations')->where('id', $workspace->id)->update(['name' => 'Vyrobel Test Workspace']);
    $locked = newDemoOrg();
    DB::table('organizations')->where('id', $locked->id)->update(['lifecycle_lock' => 'confirm']);
    $ordinary = newDemoOrg();

    $kept = [
        vy22Subscription((string) $internal->id, 'pro_monthly', 'trialing', null, 9900),
        vy22Subscription((string) $workspace->id, 'essential_monthly', 'trialing', null, 4900),
        vy22Subscription((string) $locked->id, 'pro_yearly', 'trialing', null, 99000),
    ];
    $moved = vy22Subscription((string) $ordinary->id, 'pro_monthly', 'trialing', null, 9900);

    vy22Migration()->up();

    foreach ($kept as $id) {
        expect(DB::table('subscriptions')->where('id', $id)->value('terms_pricing_type'))->toBe(Plan::PRICING_FLAT);
    }
    // …and the run was not a no-op: an ordinary trial beside them moved
    expect(DB::table('subscriptions')->where('id', $moved)->value('terms_pricing_type'))->toBe(Plan::PRICING_PER_UNIT);
});

it('⚠️⚠️ VY-22 — the FIRST Stripe subscription re-captures the terms, even on the plan the trial was already on', function () {
    $org = newDemoOrg();
    app(BillingService::class)->ensurePlans();

    $id = vy22Subscription((string) $org->id, 'pro_monthly', 'trialing', null, 9900);   // the old flat capture

    $sub = Subscription::query()->findOrFail($id);
    $sub->update(['status' => 'active', 'stripe_subscription_id' => 'sub_first_'.Str::random(6)]);   // same plan_id

    $sub->refresh();
    expect($sub->terms_pricing_type)->toBe(Plan::PRICING_PER_UNIT)
        ->and((int) $sub->terms_unit_rate_minor)->toBe(1400);

    // …and once paid the terms are FROZEN: a later catalogue edit does not reach them
    Plan::query()->where('code', 'pro_monthly')->update(['unit_rate_minor' => 9999]);
    $sub->update(['status' => 'past_due']);
    expect((int) $sub->fresh()->terms_unit_rate_minor)->toBe(1400);
});

it('⚠️ VY-22 — the billing page works out the yearly saving at the org\'s OWN tier rate', function () {
    seedScenario(3);
    app(BillingService::class)->ensurePlans();
    $units = BillableUnits::count();
    expect($units)->toBeGreaterThan(0);   // non-vacuity: there are units to multiply

    // a year = ten months, so the saving is two months of the tier's rate on every unit
    expect(SubscriptionPricing::yearlySavingMinor('pro'))->toBe($units * 1400 * 2)
        ->and(SubscriptionPricing::yearlySavingMinor('essential'))->toBe($units * 900 * 2)
        ->and(SubscriptionPricing::current('monthly', 'pro')['per_unit_minor'])->toBe(1400);
});

it('⚠️ VY-22 — checkout shows the rate, the real unit count and their product: the figure Stripe is sent', function () {
    $s = seedScenario(3);
    app(BillingService::class)->ensurePlans();
    Subscription::create([
        'organization_id' => $s['org']->id, 'plan_id' => app(BillingService::class)->trialPlan()->id,
        'status' => 'trialing', 'trial_ends_at' => now()->addDays(10),
    ]);
    $units = BillableUnits::count();
    $plan = Plan::query()->where('code', 'essential_monthly')->firstOrFail();
    expect($plan->quantityFor())->toBe($units);   // the quantity the checkout sends Stripe

    $total = '€'.number_format($units * 9, 2);
    $this->actingAs(operatorUser($s, [], 'Property Owner'))->get('/app/billing/checkout?plan=essential&interval=monthly')
        ->assertOk()
        ->assertSee('Price per unit')->assertSee('€9.00 per month')
        ->assertSee($total)
        ->assertSee('tax calculated at checkout');
});

it('⚠️ VY-22 — an ESSENTIAL org\'s billing page offers the yearly saving at Essential\'s rate, not the trial tier\'s', function () {
    $s = seedScenario(3);
    app(BillingService::class)->ensurePlans();
    Subscription::create([
        'organization_id' => $s['org']->id, 'plan_id' => Plan::query()->where('code', 'essential_monthly')->value('id'),
        'status' => 'active', 'current_period_end' => now()->addMonth(),
    ]);
    $units = BillableUnits::count();

    // two months of €9 on every unit — at Pro's €14 (the trial tier) it would read differently
    $this->actingAs(operatorUser($s, [], 'Property Owner'))->get('/app/billing')
        ->assertOk()
        ->assertSee('Switch to yearly · save €'.number_format($units * 9 * 2, 2))
        ->assertDontSee('save €'.number_format($units * 14 * 2, 2));
});
