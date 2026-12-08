<?php

use App\Models\Plan;
use App\Models\Subscription;
use App\Payments\Stripe\FakeStripeClient;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/*
 * Release 2 · A3 (2026-12-08) — a valid signature proves an event came through our endpoint's secret, not that it belongs here.
 * Before any handler: an event of the OTHER Stripe mode, a connected account's event at the account endpoint, and an unknown
 * connected account at the Connect endpoint are recorded `failed` with the reason, answered 202, and never acted on. And a
 * completed Checkout page that sold no subscription (a guest's card page) no longer reaches billing's activate().
 */

/** POST a signed event to a Stripe endpoint; returns the response and the event id. */
function gatePost(string $path, array $event): array
{
    $event += ['id' => 'evt_gate_'.Str::lower(Str::random(16))];
    $raw = json_encode($event, JSON_THROW_ON_ERROR);
    $secret = (string) config($path === '/webhooks/stripe/connect' ? 'services.stripe.connect_webhook_secret' : 'services.stripe.webhook_secret');
    $response = test()->call('POST', $path, [], [], [], ['HTTP_STRIPE_SIGNATURE' => FakeStripeClient::signature($raw, $secret), 'CONTENT_TYPE' => 'application/json'], $raw);

    return [$response, $event['id']];
}

function gateRow(string $eventId): ?object
{
    return DB::table('webhook_events')->where('source', 'stripe')->where('external_event_id', $eventId)->first();
}

/** An organisation on a trialing subscription. */
function gateTrial(): Subscription
{
    $org = newDemoOrg();
    app(BillingService::class)->ensurePlans();

    return Subscription::create([
        'organization_id' => $org->id, 'plan_id' => Plan::query()->where('code', 'essential_monthly')->firstOrFail()->id,
        'status' => 'trialing', 'trial_ends_at' => now()->addDays(10),
    ]);
}

/** A subscription page completing — the event billing activates on. */
function gateCompleted(Subscription $sub, array $top = [], array $object = []): array
{
    return gatePost('/webhooks/stripe', $top + ['type' => 'checkout.session.completed', 'data' => ['object' => $object + [
        'object' => 'checkout.session', 'id' => 'cs_gate_'.Str::random(8), 'mode' => 'subscription',
        'customer' => 'cus_gate_'.Str::random(6), 'subscription' => 'sub_gate_'.Str::random(6),
        'metadata' => ['organization_id' => (string) $sub->organization_id],
    ]]]);
}

it('⚠️⚠️ refuses an event of the other Stripe mode — a live "page paid" never activates a test deployment, and the reverse', function () {
    config()->set('services.stripe.mode', 'test');
    $sub = gateTrial();
    [$response, $id] = gateCompleted($sub, ['livemode' => true]);
    $response->assertStatus(202)->assertJson(['status' => 'unresolved']);
    expect($sub->fresh()->status)->toBe('trialing')
        ->and(gateRow($id)->status)->toBe('failed')
        ->and(gateRow($id)->error)->toContain('a live-mode event reached a deployment in test mode');
    gateCompleted($sub, ['livemode' => false])[0]->assertStatus(202);
    expect($sub->fresh()->status)->toBe('active');

    config()->set('services.stripe.mode', 'live');
    $live = gateTrial();
    [, $testEvent] = gateCompleted($live, ['livemode' => false]);
    expect($live->fresh()->status)->toBe('trialing')
        ->and(gateRow($testEvent)->error)->toContain('a test-mode event reached a deployment in live mode');
    gateCompleted($live, ['livemode' => true]);
    expect($live->fresh()->status)->toBe('active');

    // ⚠️ the documented limit (StripeWebhookGate): an event that states no mode is acted on — real Stripe always states it
    $silent = gateTrial();
    gateCompleted($silent);
    expect($silent->fresh()->status)->toBe('active');
});

it('⚠️ acts on no Stripe event at all while STRIPE_MODE is unknown', function () {
    config()->set('services.stripe.mode', 'prod');
    $sub = gateTrial();
    [, $id] = gateCompleted($sub, ['livemode' => false]);
    expect($sub->fresh()->status)->toBe('trialing')
        ->and(gateRow($id)->status)->toBe('failed')
        ->and(gateRow($id)->error)->toContain('STRIPE_MODE is neither');
});

it('⚠️ refuses a connected account\'s event at the account endpoint', function () {
    $sub = gateTrial();
    [, $id] = gateCompleted($sub, ['livemode' => false, 'account' => 'acct_gate_'.Str::random(8)]);
    expect($sub->fresh()->status)->toBe('trialing')
        ->and(gateRow($id)->status)->toBe('failed')
        ->and(gateRow($id)->error)->toContain('Connect events belong to /webhooks/stripe/connect');
});

it('⚠️ at the Connect endpoint, refuses an account this deployment does not know and lets a known one through', function () {
    $s = seedScenario(1);
    $known = onboardOrgForCards($s);
    $unknown = 'acct_gate_unknown_'.Str::random(6);

    [$response, $id] = gatePost('/webhooks/stripe/connect', ['type' => 'account.updated', 'livemode' => false, 'account' => $unknown,
        'data' => ['object' => ['id' => $unknown, 'object' => 'account', 'payouts_enabled' => true]]]);
    $response->assertStatus(202);
    expect(gateRow($id)->status)->toBe('failed')->and(gateRow($id)->error)->toContain('a connected account this deployment does not know');

    // the operator's own account passes the gate and reaches its handler (which records it as routine)
    [, $ok] = gatePost('/webhooks/stripe/connect', ['type' => 'account.updated', 'livemode' => false, 'account' => $known,
        'data' => ['object' => ['id' => $known, 'object' => 'account', 'payouts_enabled' => true]]]);
    expect(gateRow($ok)->status)->toBe('ignored')->and(gateRow($ok)->error)->toContain('Connect account');
});

it('⚠️⚠️ never activates billing on a completed page that sold no subscription (a guest\'s card page)', function () {
    $sub = gateTrial();
    [, $id] = gateCompleted($sub, ['livemode' => false], ['mode' => 'payment', 'subscription' => null]);
    expect($sub->fresh()->status)->toBe('trialing')
        ->and(gateRow($id)->status)->toBe('failed')
        ->and(gateRow($id)->error)->toContain('Checkout page');

    gateCompleted($sub, ['livemode' => false], ['mode' => 'subscription']);
    expect($sub->fresh()->status)->toBe('active');
});
