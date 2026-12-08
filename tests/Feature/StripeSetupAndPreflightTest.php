<?php

declare(strict_types=1);

use App\Models\Owner;
use App\Models\Plan;
use App\Models\PlatformAdminAction;
use App\Payments\Stripe\FakeStripeAccountSetup;
use App\Payments\Stripe\StripeAccountSetupResolver;
use App\Payments\Stripe\StripeSetupRefusedException;
use App\Payments\Stripe\StripeWebhookEvents;
use App\Support\Billing\StripePriceSpec;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Stripe\Exception\AuthenticationException;

// ⚠️⚠️ RELEASE 2 · A10 (his answer of 2026-12-08: "Server settings + one command") — `stripe:setup` makes the plan Prices and the two
// webhook endpoints in HIS Stripe account; `stripe:preflight` checks a key set before the site is switched to it: the settings, that
// every plan's Price charges exactly what the plan shows (the dashboard check no test could do), that each endpoint exists once, is on
// and is sent every event its receiver acts on, Connect, and — for live — F5. Neither charges or moves money; neither prints a key.

uses(DatabaseTransactions::class);

const SP_TEST_SECRET = 'sk_test_'.'SpTestSecretKey000000001';
const SP_LIVE_SECRET = 'sk_live_'.'SpLiveSecretKey000000001';
const SP_HOOK = 'whsec_SpAccountHookSecret000001';
const SP_CONNECT_HOOK = 'whsec_SpConnectHookSecret00001';

/** Both key sets configured, two active flat plans of our own (every other plan switched off), and the fake Stripe account bound. */
function stripeSetupWorld(): FakeStripeAccountSetup
{
    config([
        'services.stripe.mode' => 'test',
        'services.stripe.test' => ['key' => 'pk_test_SpPublishable0000000001', 'secret' => SP_TEST_SECRET, 'webhook_secret' => SP_HOOK, 'connect_webhook_secret' => SP_CONNECT_HOOK],
        'services.stripe.live' => ['key' => 'pk_live_SpPublishable0000000001', 'secret' => SP_LIVE_SECRET, 'webhook_secret' => 'whsec_SpLiveHook0000000000001', 'connect_webhook_secret' => 'whsec_SpLiveConnect000000001'],
        'app.url' => 'https://vyrobel.example',
    ]);
    URL::forceRootUrl('https://vyrobel.example');
    URL::forceScheme('https');

    Plan::query()->update(['is_active' => false]);
    $tag = 'zz'.Str::lower(Str::random(6));
    foreach (['monthly' => 4900, 'yearly' => 49000] as $interval => $minor) {
        Plan::query()->create(['code' => "{$tag}_{$interval}", 'name' => 'Spec '.$tag, 'price_minor' => $minor, 'currency' => 'EUR',
            'pricing_type' => Plan::PRICING_FLAT, 'interval' => $interval, 'is_active' => true, 'stripe_price_id' => null]);
    }

    $fake = new FakeStripeAccountSetup;
    app()->instance(StripeAccountSetupResolver::class, $fake);

    return $fake;
}

/** @return list<Plan> */
function spPlans(): array
{
    return Plan::query()->where('is_active', true)->orderBy('code')->get()->all();
}

/** His account as it should be: each plan names a Price that charges what it shows; both endpoints; Connect on. */
function spReady(FakeStripeAccountSetup $fake, string $mode = 'test'): void
{
    $fake->mode = $mode;
    foreach (spPlans() as $plan) {
        $id = 'price_'.Str::lower(Str::random(12));
        $fake->addPrice($id, StripePriceSpec::for($plan));
        $plan->forceFill([Plan::priceColumnFor($mode) => $id])->save();
    }
    $fake->addEndpoint(route('webhooks.stripe'), StripeWebhookEvents::ACCOUNT);
    $fake->addEndpoint(route('webhooks.stripe.connect'), StripeWebhookEvents::CONNECT);
    $fake->connectedAccounts = 1;
}

/** @return array{0: int, 1: string} */
function spRun(string $command): array
{
    $code = Artisan::call($command);

    return [$code, Artisan::output()];
}

function spNoSecretIn(string $output, FakeStripeAccountSetup $fake): void
{
    foreach ([SP_TEST_SECRET, SP_LIVE_SECRET, SP_HOOK, SP_CONNECT_HOOK, 'SpTestSecretKey'] as $needle) {
        expect($output)->not->toContain($needle);
    }
    // any signing secret at all ("whsec_" alone is the hint the output gives, not a secret)
    expect(preg_match('/whsec_[A-Za-z0-9]{8,}/', $output))->toBe(0);
    foreach ($fake->endpoints as $endpoint) {
        expect($output)->not->toContain($endpoint['secret']);
    }
}

// ── 1. preflight ──────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('⚠️⚠️ preflight: a ready test set passes — and it only READ: nothing created or changed, no key printed', function () {
    $fake = stripeSetupWorld();
    spReady($fake);

    [$code, $out] = spRun('stripe:preflight --mode=test');

    expect($code)->toBe(0, $out)
        ->and($out)->toContain('the test set is ready')
        ->and($out)->toContain('STRIPE_TEST_SECRET is a test-mode secret key')
        ->and($out)->toContain('EUR 49.00 every month, tax inclusive')
        ->and($out)->toContain('sent every event type its receiver acts on');
    expect(collect($fake->calls)->filter(fn (string $c): bool => str_starts_with($c, 'create') || str_starts_with($c, 'update'))->all())->toBe([]);
    spNoSecretIn($out, $fake);
});

it('⚠️⚠️ preflight: a Price that charges a DIFFERENT amount than the plan shows fails — the dashboard check, done', function () {
    $fake = stripeSetupWorld();
    spReady($fake);
    $plan = spPlans()[0];
    $fake->prices[$plan->stripe_price_id]['unit_amount'] = 8900;

    [$code, $out] = spRun('stripe:preflight --mode=test');

    expect($code)->toBe(1)
        ->and($out)->toContain("{$plan->code} → {$plan->stripe_price_id}: it charges EUR 89.00, the plan shows EUR 49.00")
        ->and($out)->toContain('the test set is NOT ready');
});

it('preflight: a Price of the other mode, archived, renewing yearly instead of monthly, or exclusive on a VAT-inclusive plan fails', function (string $field, mixed $value, string $says) {
    $fake = stripeSetupWorld();
    spReady($fake);
    $plan = spPlans()[0];   // the monthly one
    $fake->prices[$plan->stripe_price_id][$field] = $value;

    [$code, $out] = spRun('stripe:preflight --mode=test');

    expect($code)->toBe(1)->and($out)->toContain($says);
})->with([
    'other mode' => ['livemode', true, 'it belongs to the other Stripe mode'],
    'archived' => ['active', false, 'it is archived in Stripe'],
    'yearly' => ['interval', 'year', 'it renews every 1 year, the plan every month'],
    'tax' => ['tax_behavior', 'exclusive', 'its tax behaviour is exclusive, the plan needs inclusive'],
    'metered' => ['usage_type', 'metered', 'it is a metered price'],
]);

it('⚠️ preflight: a PER-UNIT plan whose tax Stripe adds needs an EXCLUSIVE Price — an inclusive one fails', function () {
    $fake = stripeSetupWorld();
    config(['billing.stripe_tax_behavior' => 'exclusive']);
    $unit = Plan::query()->create(['code' => 'zz'.Str::lower(Str::random(6)).'_monthly', 'name' => 'Per unit', 'price_minor' => 0, 'unit_rate_minor' => 900,
        'currency' => 'EUR', 'pricing_type' => Plan::PRICING_PER_UNIT, 'interval' => 'monthly', 'is_active' => true]);
    spReady($fake);
    expect(StripePriceSpec::for($unit)['tax_behavior'])->toBe('exclusive')
        ->and(StripePriceSpec::for($unit)['unit_amount'])->toBe(900);
    [$code] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(0);

    $fake->prices[$unit->fresh()->stripe_price_id]['tax_behavior'] = 'inclusive';
    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(1)->and($out)->toContain('its tax behaviour is inclusive, the plan needs exclusive');
});

it('preflight: a plan with no Price, or a placeholder one, fails — and Stripe is not asked about it', function () {
    $fake = stripeSetupWorld();
    spReady($fake);
    [$a, $b] = spPlans();
    $a->forceFill(['stripe_price_id' => null])->save();
    $b->forceFill(['stripe_price_id' => 'price_fake_whatever'])->save();

    [$code, $out] = spRun('stripe:preflight --mode=test');

    expect($code)->toBe(1)
        ->and($out)->toContain("{$a->code}: no test-mode Price id")
        ->and($out)->toContain("{$b->code}: names price_fake_whatever, which is not a Stripe Price")
        ->and(collect($fake->calls)->filter(fn (string $c): bool => $c === 'price')->count())->toBe(0);
});

it('⚠️ preflight: an endpoint that is missing, switched off, short of events, or there TWICE fails; "every event" passes', function () {
    $fake = stripeSetupWorld();
    spReady($fake);
    $account = route('webhooks.stripe');
    $connect = route('webhooks.stripe.connect');

    $fake->endpoints = [];
    $fake->addEndpoint($account, ['*']);
    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(1)->and($out)->toContain("{$connect}: no webhook endpoint")
        ->and($out)->toContain("{$account} (");   // '*' = every event: no ✗ for it

    $fake->endpoints = [];
    $fake->addEndpoint($account, StripeWebhookEvents::ACCOUNT, 'disabled');
    $fake->addEndpoint($connect, array_values(array_diff(StripeWebhookEvents::CONNECT, ['transfer.updated', 'account.updated'])));
    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(1)->and($out)->toContain('Stripe has switched it off (disabled)')
        ->and($out)->toContain('not sent 2 event type(s) its receiver acts on: account.updated, transfer.updated');

    $fake->endpoints = [];
    $fake->addEndpoint($account, StripeWebhookEvents::ACCOUNT);
    $fake->addEndpoint($account, StripeWebhookEvents::ACCOUNT);
    $fake->addEndpoint($connect, StripeWebhookEvents::CONNECT);
    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(1)->and($out)->toContain("{$account}: 2 endpoints");
});

it('⚠️ preflight: a missing or wrong-mode key, a missing signing secret, or the SAME secret twice fails — named, never shown', function () {
    $fake = stripeSetupWorld();
    spReady($fake);
    config(['services.stripe.test.connect_webhook_secret' => SP_HOOK]);

    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(1)->and($out)->toContain('STRIPE_TEST_WEBHOOK_SECRET and STRIPE_TEST_CONNECT_WEBHOOK_SECRET are the same');
    spNoSecretIn($out, $fake);

    config(['services.stripe.test.connect_webhook_secret' => 'sk_test_NotAHookSecret000001']);
    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(1)->and($out)->toContain('STRIPE_TEST_CONNECT_WEBHOOK_SECRET is not a webhook signing secret (they start whsec_)')
        ->and($out)->not->toContain('NotAHookSecret');

    config(['services.stripe.test.webhook_secret' => null, 'services.stripe.test.secret' => SP_LIVE_SECRET]);
    $fake->calls = [];
    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(1)
        ->and($out)->toContain('STRIPE_TEST_WEBHOOK_SECRET is not set')
        ->and($out)->toContain('STRIPE_TEST_SECRET is not a test-mode secret key')
        ->and($out)->toContain('not asked:');
    spNoSecretIn($out, $fake);
    expect($fake->calls)->toBe([]);   // a refused set is never used
});

it('⚠️⚠️ preflight: a Stripe failure is named by its kind and code — NEVER by its message, which repeats part of the key', function () {
    $fake = stripeSetupWorld();
    spReady($fake);
    $fake->failWith = AuthenticationException::factory('Invalid API Key provided: '.SP_TEST_SECRET, 401, null, null, null, 'api_key_expired');

    [$code, $out] = spRun('stripe:preflight --mode=test');

    expect($code)->toBe(1)
        ->and($out)->toContain('the key does not answer (AuthenticationException, HTTP 401, code api_key_expired)')
        ->and($out)->not->toContain('Invalid API Key');
    spNoSecretIn($out, $fake);
});

it('preflight: Connect that does not answer fails', function () {
    $fake = stripeSetupWorld();
    spReady($fake);
    $fake->connectFailsWith = new RuntimeException('Connect is not enabled');

    [$code, $out] = spRun('stripe:preflight --mode=test');

    expect($code)->toBe(1)->and($out)->toContain('Connect does not answer (RuntimeException)');
});

it('⚠️⚠️ preflight live: refused outside production; in production it needs F5 — a test-mode transfer Stripe confirmed', function () {
    $fake = stripeSetupWorld();
    spReady($fake, 'live');

    [$code, $out] = spRun('stripe:preflight --mode=live');
    expect($code)->toBe(1)->and($out)->toContain('Live mode is refused outside production.')->and($out)->toContain('not asked:');
    expect($fake->calls)->toBe([]);

    app()['env'] = 'production';
    [$code, $out] = spRun('stripe:preflight --mode=live');
    expect($code)->toBe(1)
        ->and($out)->toContain('no test-mode transfer to an owner that Stripe confirmed yet')
        ->and($out)->toContain('STRIPE_LIVE_CONFIRMED is not set yet');
    spNoSecretIn($out, $fake);

    // a FAKE transfer never counts; a real test-mode one Stripe confirmed does
    $s = seedScenario(1);
    $owner = Owner::factory()->create(['user_id' => null]);
    // one statement each, for its own month: the database refuses a second paid payout for one statement, and two statements for one period
    $month = 0;
    $payout = function (string $ref, ?bool $live) use ($s, $owner, &$month): void {
        $statement = (string) Str::ulid();
        $start = now()->startOfMonth()->subMonths(++$month);
        DB::table('owner_statements')->insert(['id' => $statement, 'organization_id' => $s['org']->id, 'owner_id' => $owner->id,
            'period_start' => $start->toDateString(), 'period_end' => $start->copy()->endOfMonth()->toDateString(), 'currency' => 'EUR', 'source_currency' => 'EUR', 'status' => 'paid',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('payouts')->insert(['id' => (string) Str::ulid(), 'organization_id' => $s['org']->id, 'owner_id' => $owner->id,
            'owner_statement_id' => $statement, 'amount_minor' => 1000, 'currency' => 'EUR', 'rail' => 'stripe_connect',
            'status' => 'paid', 'external_ref' => $ref, 'livemode' => $live, 'created_at' => now(), 'updated_at' => now()]);
    };
    $payout('tr_fake_abcdef', false);
    $payout('tr_1LiveOne', true);
    [$code, $out] = spRun('stripe:preflight --mode=live');
    expect($out)->toContain('no test-mode transfer to an owner that Stripe confirmed yet');

    $payout('tr_1TestOne', false);
    [$code, $out] = spRun('stripe:preflight --mode=live');
    expect($code)->toBe(0, $out)->and($out)->toContain('1 test-mode transfer(s) to an owner that Stripe confirmed');
});

// ── 2. setup ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('⚠️⚠️ setup: makes each plan its Price and both endpoints, wires the plans (audited), prints no secret — and preflight then passes', function () {
    $fake = stripeSetupWorld();
    $before = PlatformAdminAction::query()->where('action', 'platform.plan.stripe_price_wired')->count();

    [$code, $out] = spRun('stripe:setup --mode=test');

    expect($code)->toBe(0, $out)->and($out)->toContain('(created)');
    foreach (spPlans() as $plan) {
        expect($plan->stripe_price_id)->toStartWith('price_')
            ->and($plan->stripe_price_id_live)->toBeNull()
            ->and(StripePriceSpec::problems($plan, $fake->prices[$plan->stripe_price_id], 'test'))->toBe([]);
    }
    expect(PlatformAdminAction::query()->where('action', 'platform.plan.stripe_price_wired')->count())->toBe($before + 2);

    $byUrl = collect($fake->endpoints)->keyBy('url');
    expect($byUrl[route('webhooks.stripe')]['enabled_events'])->toBe(StripeWebhookEvents::ACCOUNT)
        ->and($byUrl[route('webhooks.stripe')]['connect'])->toBeFalse()
        ->and($byUrl[route('webhooks.stripe.connect')]['enabled_events'])->toBe(StripeWebhookEvents::CONNECT)
        ->and($byUrl[route('webhooks.stripe.connect')]['connect'])->toBeTrue()
        ->and($out)->toContain('Reveal — STRIPE_TEST_WEBHOOK_SECRET')
        ->and($out)->toContain('Reveal — STRIPE_TEST_CONNECT_WEBHOOK_SECRET');
    spNoSecretIn($out, $fake);

    $fake->connectedAccounts = 1;
    [$code, $out] = spRun('stripe:preflight --mode=test');
    expect($code)->toBe(0, $out);
});

it('⚠️ setup run AGAIN creates nothing, rewires nothing, audits nothing', function () {
    $fake = stripeSetupWorld();
    spRun('stripe:setup --mode=test');
    $prices = $fake->prices;
    $endpoints = $fake->endpoints;
    $wired = collect(spPlans())->pluck('stripe_price_id', 'code')->all();
    $audits = PlatformAdminAction::query()->where('action', 'platform.plan.stripe_price_wired')->count();
    $fake->calls = [];

    [$code, $out] = spRun('stripe:setup --mode=test');

    expect($code)->toBe(0, $out)
        ->and($fake->prices)->toBe($prices)
        ->and($fake->endpoints)->toBe($endpoints)
        ->and(collect(spPlans())->pluck('stripe_price_id', 'code')->all())->toBe($wired)
        ->and(PlatformAdminAction::query()->where('action', 'platform.plan.stripe_price_wired')->count())->toBe($audits)
        ->and(collect($fake->calls)->filter(fn (string $c): bool => str_starts_with($c, 'create') || str_starts_with($c, 'update'))->all())->toBe([])
        ->and($out)->toContain('already there');
});

it('setup completes an existing endpoint (events added, switched back on) — never a second one; two for one address are refused', function () {
    $fake = stripeSetupWorld();
    $id = $fake->addEndpoint(route('webhooks.stripe'), ['invoice.paid', 'customer.created'], 'disabled');

    [$code, $out] = spRun('stripe:setup --mode=test');

    expect($code)->toBe(0, $out)
        ->and(collect($fake->endpoints)->where('url', route('webhooks.stripe'))->count())->toBe(1)
        ->and($fake->endpoints[$id]['status'])->toBe('enabled')
        ->and(array_diff(StripeWebhookEvents::ACCOUNT, $fake->endpoints[$id]['enabled_events']))->toBe([])
        ->and($fake->endpoints[$id]['enabled_events'])->toContain('customer.created')   // his own choices are kept
        ->and($out)->toContain('event type(s) added')->and($out)->toContain('switched back on');

    // the run above made the …/connect endpoint; a second one for the same address appears (made by hand in the Dashboard)
    $fake->addEndpoint(route('webhooks.stripe.connect'), StripeWebhookEvents::CONNECT);
    $count = count($fake->endpoints);
    [$code, $out] = spRun('stripe:setup --mode=test');
    expect($code)->toBe(1)->and($out)->toContain(route('webhooks.stripe.connect').': 2 endpoints already')->and(count($fake->endpoints))->toBe($count);
});

it('⚠️ setup never reuses a Price under the plan\'s key that charges something else — and does not rewire the plan', function () {
    $fake = stripeSetupWorld();
    $plan = spPlans()[0];
    $spec = StripePriceSpec::for($plan);
    $fake->products[$spec['product_id']] = 'x';
    $fake->addPrice('price_tampered', $spec, ['unit_amount' => 100]);

    [$code, $out] = spRun('stripe:setup --mode=test');

    expect($code)->toBe(1)
        ->and($out)->toContain("{$plan->code}: Stripe already has price_tampered under this plan's key, but it does not charge what the plan shows")
        ->and($plan->fresh()->stripe_price_id)->toBeNull();
});

it('⚠️⚠️ setup live: refused outside production; in production only when HE types LIVE — and it wires the LIVE column', function () {
    $fake = stripeSetupWorld();

    [$code, $out] = spRun('stripe:setup --mode=live');
    expect($code)->toBe(1)->and($out)->toContain('Live mode is refused outside production.')->and($fake->calls)->toBe([]);

    app()['env'] = 'production';
    test()->artisan('stripe:setup --mode=live')
        ->expectsQuestion('This creates products, prices and webhook endpoints in your LIVE Stripe account (it charges nobody). Type LIVE to go on', 'yes')
        ->expectsOutputToContain('not confirmed — nothing was done')
        ->assertFailed();
    expect($fake->calls)->toBe([]);

    test()->artisan('stripe:setup --mode=live')
        ->expectsQuestion('This creates products, prices and webhook endpoints in your LIVE Stripe account (it charges nobody). Type LIVE to go on', 'LIVE')
        ->assertSuccessful();
    foreach (spPlans() as $plan) {
        expect($plan->stripe_price_id_live)->toStartWith('price_')
            ->and($plan->stripe_price_id)->toBeNull()
            ->and($fake->prices[$plan->stripe_price_id_live]['livemode'])->toBeTrue();
    }
});

it('setup refuses webhook endpoints without the site\'s public https address — the prices are still made', function () {
    $fake = stripeSetupWorld();
    config(['app.url' => 'http://localhost']);

    [$code, $out] = spRun('stripe:setup --mode=test');

    expect($code)->toBe(1)
        ->and($out)->toContain("webhook endpoints need the site's public https address")
        ->and($fake->endpoints)->toBe([])
        ->and(spPlans()[0]->stripe_price_id)->toStartWith('price_');
});

it('setup refuses a plan with nothing to charge, and a key set it may not use', function () {
    $fake = stripeSetupWorld();
    spPlans()[0]->forceFill(['price_minor' => 0])->save();
    [$code, $out] = spRun('stripe:setup --mode=test');
    expect($code)->toBe(1)->and($out)->toContain('the plan has no price to charge — not created');

    config(['services.stripe.test.secret' => null]);
    $fake->calls = [];
    [$code, $out] = spRun('stripe:setup --mode=test');
    expect($code)->toBe(1)->and($out)->toContain('There is no test-mode secret key (STRIPE_TEST_SECRET). — nothing was done')
        ->and($fake->calls)->toBe([]);
});

it('the real resolver never speaks to Stripe from a test', function () {
    stripeSetupWorld();
    app()->forgetInstance(StripeAccountSetupResolver::class);

    expect(fn () => app(StripeAccountSetupResolver::class)->for('test'))
        ->toThrow(StripeSetupRefusedException::class, 'never asked from a test');
});
