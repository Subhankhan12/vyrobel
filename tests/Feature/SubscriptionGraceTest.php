<?php

declare(strict_types=1);

use App\Exceptions\Billing\SubscriptionPastDueException;
use App\Mail\SubscriptionPaymentFailedMail;
use App\Models\Plan;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Payments\Stripe\FakeStripeClient;
use App\Payments\Stripe\StripeClientInterface;
use App\Payments\Stripe\StripeSubscription;
use App\Services\BillingService;
use App\Support\Billing\SubscriptionStatus;
use App\Support\I18n\LocalDate;
use App\Support\Operator\OperatorWorkspace;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

// ⚠️⚠️ RELEASE 2 · A7 — A FAILED SUBSCRIPTION PAYMENT: 7 DAYS OF FULL ACCESS, THEN READ-ONLY.
//
// His answer of 2026-12-08 (docs/memory/briefs/LIST-2026-12-08.md): "| A subscription payment that fails | 7-day grace, then
// read-only. |". Before it, a failed payment sent the whole back office to the paywall at once. Now:
//   · the grace clock starts the first time the subscription is past due (a retry that fails again does not restart it) and
//     clears when the payment goes through — at the model, so every writer of `status` passes through it;
//   · inside the grace: full access, a warning banner, the storefront open, and reminders on days 0, 3 and 6 to the people who
//     can renew (billing.manage), each once;
//   · after it: the workspace is READ-ONLY (never the paywall) — every write refuses, the banner says why, the storefront closes;
//   · the way back is to pay the subscription's open invoice on Stripe's own page; a second subscription is refused (it would be
//     paid twice).
// Every DENY has its ALLOW beside it (a guard proven only in deny may be denying everyone).

uses(DatabaseTransactions::class);

/** A sellable storefront whose organisation is on a live Pro subscription with real Stripe ids, and its Property Owner. */
function sgWorld(): array
{
    $s = publicPropertyScenario(units: 2);
    app(BillingService::class)->ensurePlans();
    $plan = Plan::query()->where('code', 'pro_monthly')->firstOrFail();

    $s['subId'] = 'sub_'.Str::lower(Str::random(22));
    $s['cusId'] = 'cus_'.Str::lower(Str::random(22));
    $s['subscription'] = app(TenantContext::class)->runAsSuperAdmin(fn () => Subscription::create([
        'organization_id' => $s['org']->id, 'plan_id' => $plan->id, 'status' => 'active',
        'trial_ends_at' => now()->subDays(40), 'current_period_end' => now()->addDays(20),
        'stripe_subscription_id' => $s['subId'], 'stripe_customer_id' => $s['cusId'],
    ]));
    $s['owner'] = operatorUser($s, [], 'Property Owner');   // billing.manage + reservations.create
    Cache::flush();

    return $s;
}

/** Put the world's subscription past due, its grace having started $daysAgo days ago. */
function sgPastDue(array $s, int $daysAgo = 0): Subscription
{
    return app(TenantContext::class)->runAsSuperAdmin(function () use ($s, $daysAgo): Subscription {
        $subscription = Subscription::query()->whereKey($s['subscription']->getKey())->firstOrFail();
        $subscription->update(['status' => 'past_due']);
        $subscription->forceFill(['past_due_since' => now()->subDays($daysAgo)])->save();

        return $subscription->fresh();
    });
}

function sgSubscription(array $s): Subscription
{
    return app(TenantContext::class)->runAsSuperAdmin(fn (): Subscription => Subscription::query()->whereKey($s['subscription']->getKey())->firstOrFail());
}

/** A signed billing event with NO metadata — the real shape of an invoice event (Stripe does not copy subscription metadata). */
function sgWebhook(string $type, array $object): TestResponse
{
    $raw = json_encode([
        'id' => 'evt_'.Str::lower(Str::random(20)), 'type' => $type, 'created' => now()->getTimestamp(),
        'data' => ['object' => $object],
    ], JSON_THROW_ON_ERROR);

    return test()->call('POST', '/webhooks/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => FakeStripeClient::signature($raw, (string) config('services.stripe.webhook_secret')),
        'CONTENT_TYPE' => 'application/json',
    ], $raw);
}

/** What Stripe says the subscription is now (the invoice handlers re-fetch it rather than trust the payload). */
function sgStripeSays(array $s, string $status): void
{
    app(StripeClientInterface::class)->subscriptions[$s['subId']] = new StripeSubscription(
        id: $s['subId'], status: $status, customerId: $s['cusId'],
        currentPeriodEnd: now()->addDays(30)->getTimestamp(), priceIds: ['price_pro_monthly'],
    );
}

function sgBook(array $s): TestResponse
{
    return test()->actingAs($s['owner'])->post('/app/reservations/create', [
        'check_in' => '2026-09-02', 'check_out' => '2026-09-05',
        'room_type_id' => $s['roomType']->id, 'unit_id' => $s['units'][0]->id,
        'guest_first_name' => 'Grace', 'guest_last_name' => 'Period', 'adults' => '2', 'source' => 'direct',
    ]);
}

function sgReservations(array $s): int
{
    return app(TenantContext::class)->forOrganization((string) $s['org']->id, fn (): int => Reservation::query()->count());
}

function sgReadOnly(array $s): ?string
{
    return app(TenantContext::class)->forOrganization((string) $s['org']->id, fn (): ?string => app(OperatorWorkspace::class)->readOnlyReason());
}

// ── 1. The clock: started by the failed invoice, not restarted by a retry, cleared by the payment ─────────────────────────────

it('⚠️⚠️ a failed invoice starts the 7-day grace; a failed RETRY does not restart it; the paid invoice clears it', function () {
    $this->travelTo('2026-09-01 10:00:00');
    $s = sgWorld();

    sgStripeSays($s, 'past_due');
    sgWebhook('invoice.payment_failed', ['id' => 'in_'.Str::lower(Str::random(18)), 'object' => 'invoice', 'subscription' => $s['subId'], 'customer' => $s['cusId']])
        ->assertSuccessful();

    $first = sgSubscription($s);
    expect($first->status)->toBe('past_due')
        ->and($first->past_due_since?->toDateTimeString())->toBe('2026-09-01 10:00:00')
        ->and((new SubscriptionStatus($first))->graceEndsAt()?->toDateTimeString())->toBe('2026-09-08 10:00:00');

    // Stripe retries the card two days later, and it fails again: the grace still ends on the 8th.
    $this->travelTo('2026-09-03 10:00:00');
    sgWebhook('invoice.payment_failed', ['id' => 'in_'.Str::lower(Str::random(18)), 'object' => 'invoice', 'subscription' => $s['subId'], 'customer' => $s['cusId']])
        ->assertSuccessful();
    expect(sgSubscription($s)->past_due_since?->toDateTimeString())->toBe('2026-09-01 10:00:00');

    // The payment goes through: the clock and its reminders are gone.
    sgSubscription($s)->forceFill(['past_due_notices' => [0]])->saveQuietly();
    sgStripeSays($s, 'active');
    sgWebhook('invoice.paid', ['id' => 'in_'.Str::lower(Str::random(18)), 'object' => 'invoice', 'subscription' => $s['subId'], 'customer' => $s['cusId']])
        ->assertSuccessful();

    $paid = sgSubscription($s);
    expect($paid->status)->toBe('active')
        ->and($paid->past_due_since)->toBeNull()
        ->and($paid->past_due_notices)->toBeNull()
        ->and((new SubscriptionStatus($paid))->hasFullAccess())->toBeTrue();
});

it('the clock is the model\'s: any write that makes it past due starts it, any other status clears it', function () {
    $s = sgWorld();

    $subscription = sgSubscription($s);
    $subscription->update(['status' => 'past_due']);
    expect($subscription->fresh()->past_due_since)->not->toBeNull();

    $subscription->update(['status' => 'canceled']);
    expect($subscription->fresh()->past_due_since)->toBeNull();
});

// ── 2. Inside the grace: everything works, with a warning ───────────────────────────────────────────────────────────────────

it('⚠️ INSIDE the grace: full access — a booking is made, the storefront is open, the banner warns with the date', function () {
    $this->travelTo('2026-09-01 10:00:00');
    $s = sgWorld();
    sgPastDue($s, daysAgo: 6);   // the last day of the grace

    expect(sgReadOnly($s))->toBeNull();

    $this->actingAs($s['owner'])->get('/app/dashboard')->assertOk()
        ->assertSee('data-grace-banner', false)
        ->assertSee(__('components/operator/shell.payment_grace_title', ['date' => now()->addDay()->translatedFormat(LocalDate::pattern('j M'))]), false)
        ->assertDontSee(__('components/operator/shell.payment_failed_title'));

    $before = sgReservations($s);
    sgBook($s)->assertRedirect();
    expect(sgReservations($s))->toBe($before + 1);

    $this->get('book/'.$s['property']->slug)->assertOk();
});

// ── 3. Past the grace: read-only, never the paywall ─────────────────────────────────────────────────────────────────────────

it('⚠️⚠️ PAST the grace: the app stays open READ-ONLY — a booking is refused, the banner says why, the storefront is closed', function () {
    $this->travelTo('2026-09-01 10:00:00');
    $s = sgWorld();
    sgPastDue($s, daysAgo: SubscriptionStatus::GRACE_DAYS);

    expect(sgReadOnly($s))->toBe(OperatorWorkspace::READ_ONLY_PAYMENT_FAILED);

    // Not the paywall: the back office opens, with the payment-failed banner and its way to Billing.
    $this->actingAs($s['owner'])->get('/app/dashboard')->assertOk()
        ->assertSee(__('components/operator/shell.payment_failed_title'))
        ->assertSee(__('components/operator/shell.update_payment'))
        ->assertDontSee('data-grace-banner', false);
    $this->actingAs($s['owner'])->get('/app/reservations')->assertOk();

    // Every write refuses — the same gate a pause uses.
    $before = sgReservations($s);
    sgBook($s)->assertRedirect();
    expect(sgReservations($s))->toBe($before);

    $this->get('book/'.$s['property']->slug)->assertNotFound();
});

it('a past-due row written before the clock existed (no start recorded) has no grace left: read-only, as it was paywalled before', function () {
    $s = sgWorld();
    $subscription = sgPastDue($s);
    $subscription->forceFill(['past_due_since' => null])->saveQuietly();

    $status = new SubscriptionStatus($subscription->fresh());
    expect($status->inGrace())->toBeFalse()
        ->and($status->pastDueReadOnly())->toBeTrue()
        ->and(sgReadOnly($s))->toBe(OperatorWorkspace::READ_ONLY_PAYMENT_FAILED);
});

it('a member without billing.manage sees the read-only banner but no link to Billing (which would refuse them)', function () {
    $s = sgWorld();
    sgPastDue($s, daysAgo: SubscriptionStatus::GRACE_DAYS + 1);
    $desk = operatorUser($s, [], 'Front Desk');

    $this->actingAs($desk)->get('/app/dashboard')->assertOk()
        ->assertSee(__('components/operator/shell.payment_failed_title'))
        ->assertDontSee(__('components/operator/shell.update_payment'));
});

// ── 4. The way back: pay the open invoice — never a second subscription ─────────────────────────────────────────────────────

it('⚠️⚠️ Billing offers the OPEN INVOICE, not the plan list — and "Pay" goes to Stripe\'s own invoice page', function () {
    $s = sgWorld();
    sgPastDue($s, daysAgo: SubscriptionStatus::GRACE_DAYS + 1);
    app(StripeClientInterface::class)->openInvoiceUrls[$s['subId']] = 'https://invoice.stripe.com/i/acct_test/'.$s['subId'];

    $this->actingAs($s['owner'])->get('/app/billing')->assertOk()
        ->assertSee('data-past-due-card', false)
        ->assertSee(__('livewire/operator/billing.past_due_read_only_line'))
        ->assertSee(route('app.billing.pay-invoice'), false)
        ->assertDontSee(route('app.billing.subscribe'), false);

    $this->actingAs($s['owner'])->post('/app/billing/pay-invoice')
        ->assertRedirect('https://invoice.stripe.com/i/acct_test/'.$s['subId']);
});

it('"Pay" with no open invoice at Stripe (just paid, or void) says so and sends nowhere', function () {
    $s = sgWorld();
    sgPastDue($s, daysAgo: 1);

    $this->actingAs($s['owner'])->post('/app/billing/pay-invoice')
        ->assertRedirect(route('app.billing'))
        ->assertSessionHas('billing_notice', __('php/http/controllers/operator/billing_action_controller.no_invoice_to_pay'));
});

it('"Pay" for a workspace that is NOT past due goes nowhere, even if Stripe has an open invoice', function () {
    $s = sgWorld();
    app(StripeClientInterface::class)->openInvoiceUrls[$s['subId']] = 'https://invoice.stripe.com/i/acct_test/'.$s['subId'];

    $this->actingAs($s['owner'])->post('/app/billing/pay-invoice')
        ->assertRedirect(route('app.billing'))
        ->assertSessionHas('billing_notice');
});

it('"Pay" needs billing.manage', function () {
    $s = sgWorld();
    sgPastDue($s, daysAgo: 1);

    $this->actingAs(operatorUser($s, [], 'Front Desk'))->post('/app/billing/pay-invoice')->assertForbidden();
});

it('⚠️⚠️ a SECOND subscription is refused while one is past due — it would be paid twice; an active workspace may still change plan', function () {
    $s = sgWorld();
    sgPastDue($s, daysAgo: 1);

    expect(fn () => app(BillingService::class)->startCheckout($s['org']->fresh(), 'pro', 'monthly'))
        ->toThrow(SubscriptionPastDueException::class);

    $this->actingAs($s['owner'])->post('/app/billing/subscribe', ['plan' => 'pro', 'interval' => 'monthly'])
        ->assertRedirect(route('app.billing'))
        ->assertSessionHas('billing_error', __('php/http/controllers/operator/billing_action_controller.past_due_pay_invoice'));

    // ALLOW — the same workspace, paid up, reaches Stripe's checkout.
    sgSubscription($s)->update(['status' => 'active']);
    expect(app(BillingService::class)->startCheckout($s['org']->fresh(), 'pro', 'monthly')->url)->toStartWith('https://');
});

// ── 5. The reminders: days 0, 3 and 6, each once, to whoever can renew ──────────────────────────────────────────────────────

it('⚠️⚠️ reminders go out on days 0, 3 and 6 of the grace — each once, only to billing.manage holders, none after the grace', function () {
    Mail::fake();
    $this->travelTo('2026-09-01 10:00:00');
    $s = sgWorld();
    $desk = operatorUser($s, [], 'Front Desk');
    sgPastDue($s);

    $sentOn = function (int $day) use ($s): int {
        return Mail::sent(SubscriptionPaymentFailedMail::class, fn (SubscriptionPaymentFailedMail $m): bool => $m->day === $day
            && (string) $m->organization->getKey() === (string) $s['org']->getKey())->count();
    };

    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();
    expect($sentOn(0))->toBe(1);
    Mail::assertSent(SubscriptionPaymentFailedMail::class, fn ($m) => $m->hasTo($s['owner']->email) && $m->readOnlyFrom->toDateTimeString() === '2026-09-08 10:00:00');
    Mail::assertNotSent(SubscriptionPaymentFailedMail::class, fn ($m) => $m->hasTo($desk->email));

    // The hourly run again, the same day: nothing more.
    $this->travelTo('2026-09-01 11:00:00');
    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();
    expect($sentOn(0))->toBe(1);

    // Day 2: nothing due. Day 3: the second. Day 6: the third.
    $this->travelTo('2026-09-03 10:30:00');
    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();
    expect($sentOn(3))->toBe(0);
    $this->travelTo('2026-09-04 10:30:00');
    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();
    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();
    expect($sentOn(3))->toBe(1);
    $this->travelTo('2026-09-07 10:30:00');
    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();
    expect($sentOn(6))->toBe(1)
        ->and(sgSubscription($s)->past_due_notices)->toBe([0, 3, 6]);

    // Past the grace: no more mail (the banner says it now).
    $this->travelTo('2026-09-09 10:30:00');
    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();
    expect(Mail::sent(SubscriptionPaymentFailedMail::class, fn ($m) => (string) $m->organization->getKey() === (string) $s['org']->getKey())->count())->toBe(3);
});

it('a run that missed days sends only the LATEST reminder due, never a burst', function () {
    Mail::fake();
    $this->travelTo('2026-09-01 10:00:00');
    $s = sgWorld();
    sgPastDue($s, daysAgo: 4);

    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();

    $days = Mail::sent(SubscriptionPaymentFailedMail::class, fn ($m) => (string) $m->organization->getKey() === (string) $s['org']->getKey())
        ->map(fn (SubscriptionPaymentFailedMail $m): int => $m->day)->all();
    expect($days)->toBe([3]);
});

it('past the grace nothing is sent, even a reminder that was missed (the read-only banner speaks then)', function () {
    Mail::fake();
    $s = sgWorld();
    sgPastDue($s, daysAgo: SubscriptionStatus::GRACE_DAYS + 3);

    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();

    Mail::assertNotSent(SubscriptionPaymentFailedMail::class, fn ($m) => (string) $m->organization->getKey() === (string) $s['org']->getKey());
});

it('once the payment goes through, no reminder is sent', function () {
    Mail::fake();
    $s = sgWorld();
    sgPastDue($s);
    sgSubscription($s)->update(['status' => 'active']);

    $this->artisan('billing:payment-failed-reminders')->assertSuccessful();

    Mail::assertNotSent(SubscriptionPaymentFailedMail::class, fn ($m) => (string) $m->organization->getKey() === (string) $s['org']->getKey());
});
