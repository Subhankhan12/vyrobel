<?php

use App\Models\Plan;
use App\Payments\Stripe\FakeStripeClient;
use App\Payments\Stripe\StripeClient;
use App\Payments\Stripe\StripeClientInterface;
use App\Payments\Stripe\StripeMode;
use App\Payments\Stripe\StripeSubscription;
use App\Payouts\PayoutEngineMode;
use App\Support\Billing\PlanIntegrity;
use App\Support\Billing\PlanTerms;
use App\Support\Billing\PurchasedPlan;
use App\Support\Billing\StripePriceWiring;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/*
 * Release 2 · A1 + A2 (2026-12-08 — his answer "Server settings + one command": two Stripe key sets, test and live, and one
 * switch, STRIPE_MODE; he types each key himself). A1: which set is active, and when the REAL client is refused (the fake is
 * bound instead). A2: a Stripe Price exists in ONE mode, so each plan holds a test Price id and a live one, and only the
 * active mode's is ever offered to Stripe. ⚠️ No test here reaches Stripe: the real client is only CONSTRUCTED (no call).
 */

const STRIPE_ENV_NAMES = [
    'STRIPE_MODE', 'STRIPE_LIVE_CONFIRMED', 'STRIPE_KEY', 'STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET', 'STRIPE_CONNECT_WEBHOOK_SECRET',
    'STRIPE_TEST_PUBLISHABLE', 'STRIPE_TEST_SECRET', 'STRIPE_TEST_WEBHOOK_SECRET', 'STRIPE_TEST_CONNECT_WEBHOOK_SECRET',
    'STRIPE_LIVE_PUBLISHABLE', 'STRIPE_LIVE_SECRET', 'STRIPE_LIVE_WEBHOOK_SECRET', 'STRIPE_LIVE_CONNECT_WEBHOOK_SECRET',
];

/**
 * config/services.php's `stripe` block as a host with exactly these settings would read it — the environment put back after.
 *
 * @param  array<string, string>  $env
 * @return array<string, mixed>
 */
function stripeConfigWith(array $env): array
{
    $saved = [];
    foreach (STRIPE_ENV_NAMES as $name) {
        $saved[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)];
        unset($_SERVER[$name], $_ENV[$name]);
        putenv($name);
    }
    foreach ($env as $name => $value) {
        $_SERVER[$name] = $_ENV[$name] = $value;
        putenv($name.'='.$value);
    }

    try {
        return (require base_path('config/services.php'))['stripe'];
    } finally {
        foreach ($saved as $name => [$server, $envValue, $process]) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
            if ($envValue !== null) {
                $_ENV[$name] = $envValue;
            }
            if ($process !== false) {
                putenv($name.'='.$process);
            }
        }
    }
}

/** @param  array<string, mixed>  $values  services.stripe.* */
function stripeSet(array $values): void
{
    foreach ($values as $key => $value) {
        config()->set('services.stripe.'.$key, $value);
    }
}

function stripeModePlan(array $overrides = []): Plan
{
    return Plan::create(array_merge([
        'code' => 'smode_'.Str::lower(Str::random(8)), 'name' => 'Stripe mode plan', 'pricing_type' => Plan::PRICING_FLAT,
        'price_minor' => 4900, 'vat_pct' => 23, 'currency' => 'EUR', 'interval' => 'monthly', 'is_active' => true,
        'stripe_price_id' => 'price_test_'.Str::random(10), 'stripe_price_id_live' => 'price_live_'.Str::random(10),
    ], $overrides));
}

// ── A1: the two sets and the switch ─────────────────────────────────────────────────────────────────────────────────────

it('reads the old single-set names as the TEST set, and STRIPE_MODE picks which set every reader gets', function () {
    // a host that has only the old names keeps working: they are the test set, and test is the mode when none is set
    $old = stripeConfigWith(['STRIPE_SECRET' => 'sk_test_old', 'STRIPE_WEBHOOK_SECRET' => 'whsec_old', 'STRIPE_CONNECT_WEBHOOK_SECRET' => 'whsec_oldc']);
    expect($old['mode'])->toBe('test')
        ->and($old['secret'])->toBe('sk_test_old')->and($old['webhook_secret'])->toBe('whsec_old')->and($old['connect_webhook_secret'])->toBe('whsec_oldc')
        ->and($old['test']['secret'])->toBe('sk_test_old')->and($old['live']['secret'])->toBeNull()
        ->and($old['live_confirmed'])->toBeFalse();

    // the new test names win over the old ones
    expect(stripeConfigWith(['STRIPE_TEST_SECRET' => 'sk_test_new', 'STRIPE_SECRET' => 'sk_test_old'])['secret'])->toBe('sk_test_new');

    // live mode hands every reader the LIVE set — the secret and both webhook secrets
    $live = stripeConfigWith([
        'STRIPE_MODE' => 'live', 'STRIPE_LIVE_CONFIRMED' => 'true',
        'STRIPE_TEST_SECRET' => 'sk_test_a', 'STRIPE_TEST_WEBHOOK_SECRET' => 'whsec_ta',
        'STRIPE_LIVE_SECRET' => 'sk_live_b', 'STRIPE_LIVE_PUBLISHABLE' => 'pk_live_b',
        'STRIPE_LIVE_WEBHOOK_SECRET' => 'whsec_lb', 'STRIPE_LIVE_CONNECT_WEBHOOK_SECRET' => 'whsec_lbc',
    ]);
    expect($live['secret'])->toBe('sk_live_b')->and($live['key'])->toBe('pk_live_b')
        ->and($live['webhook_secret'])->toBe('whsec_lb')->and($live['connect_webhook_secret'])->toBe('whsec_lbc')
        ->and($live['test']['secret'])->toBe('sk_test_a')->and($live['live_confirmed'])->toBeTrue();

    // an unknown mode never picks the live set (and StripeMode refuses it, below)
    expect(stripeConfigWith(['STRIPE_MODE' => 'prod', 'STRIPE_SECRET' => 'sk_test_x', 'STRIPE_LIVE_SECRET' => 'sk_live_y'])['secret'])->toBe('sk_test_x');
});

it('reads the mode and each key\'s mode by its prefix', function () {
    foreach ([[null, 'test'], ['', 'test'], ['test', 'test'], ['LIVE ', 'live'], ['live', 'live'], ['prod', null], ['true', null]] as [$raw, $want]) {
        config()->set('services.stripe.mode', $raw);
        expect(StripeMode::configured())->toBe($want);
    }
    expect(StripeMode::ofKey('sk_test_1'))->toBe('test')->and(StripeMode::ofKey('rk_test_1'))->toBe('test')->and(StripeMode::ofKey('pk_test_1'))->toBe('test')
        ->and(StripeMode::ofKey('sk_live_1'))->toBe('live')->and(StripeMode::ofKey('rk_live_1'))->toBe('live')->and(StripeMode::ofKey('pk_live_1'))->toBe('live')
        ->and(StripeMode::ofKey('whsec_1'))->toBeNull()->and(StripeMode::ofKey(null))->toBeNull()->and(StripeMode::ofKey('sk_1'))->toBeNull();
});

it('⚠️⚠️ refuses the real client unless every key belongs to the mode — and names the setting, never the key', function () {
    $base = ['mode' => 'test', 'secret' => 'sk_test_s3cretvalue', 'key' => null, 'live_confirmed' => false];

    // test mode with test keys is fine — on the live server too: it moves no real money
    stripeSet($base);
    expect(StripeMode::refusals('production'))->toBe([])->and(StripeMode::refusals('local'))->toBe([]);

    $cases = [
        'a live secret in test mode' => [['secret' => 'sk_live_s3cretvalue'], 'STRIPE_TEST_SECRET is not a test-mode secret key.'],
        'no secret' => [['secret' => ''], 'There is no test-mode secret key (STRIPE_TEST_SECRET).'],
        'a publishable key in the secret\'s place' => [['secret' => 'pk_test_s3cretvalue'], 'STRIPE_TEST_SECRET is not a test-mode secret key.'],
        'a live publishable key in test mode' => [['key' => 'pk_live_s3cretvalue'], 'STRIPE_TEST_PUBLISHABLE is not a test-mode publishable key.'],
        'a secret key in the publishable\'s place' => [['key' => 'sk_test_s3cretvalue'], 'STRIPE_TEST_PUBLISHABLE is not a test-mode publishable key.'],
        'an unknown mode' => [['mode' => 'prod'], 'STRIPE_MODE is neither "test" nor "live".'],
    ];
    foreach ($cases as $why => [$change, $reason]) {
        stripeSet($base);
        stripeSet($change);
        $refusals = StripeMode::refusals('production');
        expect([$why => $refusals])->toHaveKey($why)->and($refusals)->toContain($reason)
            ->and(json_encode($refusals))->not->toContain('s3cretvalue');
    }

    // live: refused outside production, and in production until HE sets STRIPE_LIVE_CONFIRMED (after F5)
    stripeSet(['mode' => 'live', 'secret' => 'sk_live_s3cretvalue', 'key' => 'pk_live_s3cretvalue', 'live_confirmed' => false]);
    expect(StripeMode::refusals('local'))->toBe(['Live mode is refused outside production.', 'Live mode waits for STRIPE_LIVE_CONFIRMED — his step, after F5.'])
        ->and(StripeMode::refusals('production'))->toBe(['Live mode waits for STRIPE_LIVE_CONFIRMED — his step, after F5.']);
    stripeSet(['live_confirmed' => true]);
    expect(StripeMode::refusals('production'))->toBe([])
        ->and(StripeMode::refusals('local'))->toBe(['Live mode is refused outside production.']);
    stripeSet(['secret' => 'rk_live_restricted']);   // a restricted live key is a live key
    expect(StripeMode::refusals('production'))->toBe([]);
    stripeSet(['secret' => 'sk_test_s3cretvalue']);   // a test key in live mode
    expect(StripeMode::refusals('production'))->toBe(['STRIPE_LIVE_SECRET is not a live-mode secret key.']);
});

it('⚠️⚠️ binds the fake client whenever the mode refuses, and logs why without a key', function () {
    Log::spy();
    stripeSet(['fake' => false, 'mode' => 'live', 'secret' => 'sk_live_s3cretvalue', 'key' => null, 'live_confirmed' => true]);
    app()->forgetInstance(StripeClientInterface::class);
    expect(app(StripeClientInterface::class))->toBeInstanceOf(FakeStripeClient::class);   // live outside production
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => str_contains($message, 'real client was refused')
        && in_array('Live mode is refused outside production.', $context['reasons'], true)
        && ! str_contains((string) json_encode($context), 's3cretvalue'))->once();

    // a test key in test mode reaches the REAL client (constructed only — nothing here calls Stripe)
    stripeSet(['mode' => 'test', 'secret' => 'sk_test_s3cretvalue', 'live_confirmed' => false]);
    app()->forgetInstance(StripeClientInterface::class);
    expect(app(StripeClientInterface::class))->toBeInstanceOf(StripeClient::class);

    // …and a test publishable key beside it does not change that; a live one does
    stripeSet(['key' => 'pk_live_x']);
    app()->forgetInstance(StripeClientInterface::class);
    expect(app(StripeClientInterface::class))->toBeInstanceOf(FakeStripeClient::class);

    // STRIPE_FAKE still wins over everything
    stripeSet(['fake' => true, 'key' => null]);
    app()->forgetInstance(StripeClientInterface::class);
    expect(app(StripeClientInterface::class))->toBeInstanceOf(FakeStripeClient::class);
    app()->forgetInstance(StripeClientInterface::class);
});

it('says what the bound client speaks to — and the payout engine never says "live" over the fake', function () {
    stripeSet(['fake' => true, 'mode' => 'live', 'secret' => 'sk_live_x', 'key' => null, 'live_confirmed' => true]);
    expect(StripeMode::effective('production'))->toBe(StripeMode::FAKE);

    stripeSet(['fake' => false, 'mode' => 'test', 'secret' => 'sk_test_x']);
    expect(StripeMode::effective('production'))->toBe(StripeMode::TEST);
    stripeSet(['mode' => 'live', 'secret' => 'sk_live_x']);
    expect(StripeMode::effective('production'))->toBe(StripeMode::LIVE)->and(StripeMode::effective('local'))->toBe(StripeMode::FAKE);

    app()->detectEnvironment(fn () => 'production');
    try {
        // ⚠️ before 2026-12-08 this read "live": a live key in production, while STRIPE_FAKE=true bound the fake
        stripeSet(['fake' => true]);
        expect(PayoutEngineMode::current())->toBe('test');
        stripeSet(['fake' => false, 'live_confirmed' => false]);
        expect(PayoutEngineMode::current())->toBe('test');
        stripeSet(['live_confirmed' => true]);
        expect(PayoutEngineMode::current())->toBe('live');
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

// ── A2: one Stripe Price per mode ───────────────────────────────────────────────────────────────────────────────────────

it('keeps one Stripe Price id per mode on a plan, and reads the active mode\'s', function () {
    $plan = stripeModePlan(['stripe_price_id' => 'price_test_one', 'stripe_price_id_live' => 'price_live_one']);

    stripeSet(['mode' => 'test']);
    expect(Plan::priceColumnFor())->toBe('stripe_price_id')->and($plan->stripePriceIdForMode())->toBe('price_test_one')
        ->and(PlanTerms::fromPlan($plan)->stripePriceId)->toBe('price_test_one');

    stripeSet(['mode' => 'live']);
    expect(Plan::priceColumnFor())->toBe('stripe_price_id_live')->and($plan->stripePriceIdForMode())->toBe('price_live_one')
        ->and(PlanTerms::fromPlan($plan)->stripePriceId)->toBe('price_live_one')
        ->and($plan->stripePriceIdForMode(StripeMode::TEST))->toBe('price_test_one');

    $plan->update(['stripe_price_id_live' => '  ']);
    expect($plan->fresh()->stripePriceIdForMode())->toBeNull();
});

it('⚠️⚠️ never offers the live account a test Price: a plan with only a test Price is not sold in live mode', function () {
    $onlyTest = stripeModePlan(['stripe_price_id_live' => null]);
    $both = stripeModePlan(['stripe_price_id_live' => 'price_live_both']);

    stripeSet(['mode' => 'test']);
    expect(PlanIntegrity::blockedFromActivation($onlyTest))->toBeNull();

    stripeSet(['mode' => 'live']);
    expect(PlanIntegrity::blockedFromActivation($onlyTest))->toBe(__('php/support/billing/plan_integrity.no_price_id'))
        ->and(PlanIntegrity::blockedFromActivation($both))->toBeNull();

    // the checkout gate, on the real production money path
    app()->detectEnvironment(fn () => 'production');
    stripeSet(['fake' => false]);
    try {
        expect(StripePriceWiring::priceIdFor($both))->toBe('price_live_both');
        expect(fn () => StripePriceWiring::priceIdFor($onlyTest))->toThrow(RuntimeException::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
        stripeSet(['fake' => true]);
    }
});

it('names the bought plan from the active mode\'s Price only', function () {
    $plan = stripeModePlan();
    $paid = fn (string $price): PurchasedPlan => PurchasedPlan::fromSubscription(new StripeSubscription('sub_'.Str::random(8), priceIds: [$price]));

    stripeSet(['mode' => 'live']);
    expect($paid($plan->stripe_price_id_live)->plan?->getKey())->toBe($plan->getKey())
        ->and($paid($plan->stripe_price_id)->plan)->toBeNull();

    stripeSet(['mode' => 'test']);
    expect($paid($plan->stripe_price_id)->plan?->getKey())->toBe($plan->getKey())
        ->and($paid($plan->stripe_price_id_live)->plan)->toBeNull();
});

it('saves the live Price id from the admin Plans editor', function () {
    $admin = platformAdmin();
    $plan = stripeModePlan(['stripe_price_id_live' => null]);

    $this->actingAs($admin, 'admin')->put("/admin/plans/{$plan->id}", ['reason' => 'Test fixture — a written reason, as every admin write now requires.',
        'code' => $plan->code, 'name' => $plan->name, 'pricing_type' => Plan::PRICING_FLAT, 'interval' => 'monthly', 'currency' => 'EUR',
        'price' => '49.00', 'stripe_price_id' => $plan->stripe_price_id, 'stripe_price_id_live' => 'price_live_saved', 'is_active' => '1',
    ])->assertRedirect();

    expect($plan->fresh()->stripe_price_id_live)->toBe('price_live_saved')
        ->and($this->actingAs($admin, 'admin')->get("/admin/plans/{$plan->id}/edit")->assertOk()->getContent())
        ->toContain('name="stripe_price_id_live"')->toContain('price_live_saved');
});
