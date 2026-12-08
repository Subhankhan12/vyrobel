<?php

declare(strict_types=1);

use App\Mail\PaymentReminderMail;
use App\Models\Folio;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use App\Payments\Stripe\FakeStripeClient;
use App\Payments\Stripe\StripeClientInterface;
use App\Services\FolioService;
use App\Support\Email\GuestEmailPreferences;
use App\Support\Folio\FolioTotals;
use App\Support\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

// ⚠️⚠️ RELEASE 2 · A8 — CARD AT THE DESK IS A STRIPE PAYMENT LINK (his answer of 2026-12-08, docs/memory/briefs/LIST-2026-12-08.md).
//
// The desk picks "Card", types an amount, and gets a Stripe payment page for the guest — through the ONE folio card-page path
// (FolioCardPage: never two payable pages for a folio; the same amount reuses the open page). Nothing is counted at the desk: the
// money lands on the folio only when Stripe's webhook confirms it, for the amount expected (A4). Bounded by what is still owed;
// only on the organisation's own Stripe account, read live; optionally emailed to the guest (full balance only, where the property
// and the guest allow it, and not while this server's mail is off). Every DENY has its ALLOW beside it.

uses(DatabaseTransactions::class);

/** A booking whose folio owes 330.00, its organisation able to take cards (unless $cards is false), and a desk member. */
function dlWorld(bool $cards = true): array
{
    test()->travelTo('2026-09-01 10:00:00');
    $s = seedScenario(1);
    $s['account'] = $cards ? onboardOrgForCards($s) : null;
    /** @var FakeStripeClient $fake */
    $fake = app(StripeClientInterface::class);
    $fake->paymentIntentAtCreation = false;   // ⚠️ like real Stripe: a page names no PaymentIntent until the guest pays
    $s['fake'] = $fake;

    $s['guest']->update(['email' => 'desk.link.'.Str::lower(Str::random(6)).'@example.test']);
    $s['res'] = book($s, ['unit_id' => $s['units'][0]->id]);
    $folios = app(FolioService::class);
    $folio = $folios->openFolio($s['res']);
    $folios->postCharge($folio, 'room', 'Room stay', Money::of(30000, 'EUR'));
    $folios->postCharge($folio, 'tax', 'City tax', Money::of(3000, 'EUR'));

    $user = User::factory()->create();
    Membership::create(['organization_id' => $s['org']->id, 'user_id' => $user->id, 'status' => 'active']);
    $s['desk'] = grantBackOfficeRole($user, $s['org'], 'Group Admin');   // payments.record + reservations.view

    return $s;
}

function dlPay(array $s, string $amount, array $extra = []): TestResponse
{
    return test()->actingAs($s['desk'])->post(route('app.reservations.payment', $s['res']->id), array_merge([
        'amount' => $amount, 'method' => 'card', 'idempotency_key' => 'nonce-'.Str::lower(Str::random(10)),
    ], $extra));
}

/** @return list<Payment> */
function dlCardPayments(array $s): array
{
    return Payment::query()->where('reservation_id', $s['res']->id)->where('gateway', 'stripe')->orderBy('created_at')->get()->all();
}

function dlBalance(array $s): int
{
    return (int) FolioTotals::for(Folio::query()->where('reservation_id', $s['res']->id)->firstOrFail())['balance_minor'];
}

function dlNotice(): string
{
    return (string) session('folio_notice');
}

// ── 1. The link: a Stripe page for the guest, nothing counted at the desk ──────────────────────────────────────────────────────

it('⚠️⚠️ "Card" makes a Stripe payment link on the hotel\'s own account — NOTHING is counted until Stripe confirms; the page shows the link', function () {
    $s = dlWorld();

    dlPay($s, '330.00')->assertRedirect(route('app.reservations.show', $s['res']->id));
    expect(dlNotice())->toBe(__('php/http/controllers/reservation_folio_action_controller.card_link_ready'));

    $payments = dlCardPayments($s);
    expect($payments)->toHaveCount(1);
    $payment = $payments[0];
    expect($payment->status)->toBe('pending')
        ->and((int) $payment->amount_minor)->toBe(33000)
        ->and($payment->stripe_account_id)->toBe($s['account'])
        ->and($payment->metadata['source'])->toBe('desk_link')
        ->and($payment->metadata['created_by'])->toBe((string) $s['desk']->id)
        ->and(dlBalance($s))->toBe(33000);   // still owed: a link is not money

    $sessionId = (string) $payment->metadata['checkout_session_id'];
    expect($s['fake']->checkoutSessions[$sessionId]['metadata']['payment_id'])->toBe((string) $payment->id)
        ->and($s['fake']->checkoutSessions[$sessionId]['success_url'] ?? null)->toBe(route('payment-link.return').'?paid=1');

    test()->actingAs($s['desk'])->get(route('app.reservations.show', $s['res']->id))->assertOk()
        ->assertSee('data-card-link', false)
        ->assertSee($payment->metadata['checkout_url'], false);
});

it('a second press for the same amount gives the SAME link — never a second payable page', function () {
    $s = dlWorld();

    dlPay($s, '330.00');
    dlPay($s, '330.00');

    $payments = dlCardPayments($s);
    expect($payments)->toHaveCount(1)
        ->and($s['fake']->checkoutSessions)->toHaveCount(1);
});

it('Stripe confirms the payment → it is counted, and the open-link panel is gone', function () {
    $s = dlWorld();
    dlPay($s, '330.00');
    $payment = dlCardPayments($s)[0];

    $raw = json_encode(['id' => 'evt_dl_'.Str::lower(Str::random(16)), 'type' => 'payment_intent.succeeded', 'livemode' => false, 'account' => $s['account'],
        'data' => ['object' => ['id' => 'pi_dl_'.Str::lower(Str::random(14)), 'object' => 'payment_intent', 'amount_received' => 33000, 'currency' => 'eur',
            'metadata' => ['organization_id' => (string) $s['org']->id, 'payment_id' => (string) $payment->id]]]], JSON_THROW_ON_ERROR);
    test()->call('POST', '/webhooks/stripe/connect', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => FakeStripeClient::signature($raw, (string) config('services.stripe.connect_webhook_secret')),
        'CONTENT_TYPE' => 'application/json',
    ], $raw)->assertStatus(202);

    expect($payment->fresh()->status)->toBe('succeeded')
        ->and(dlBalance($s))->toBe(0);
    test()->actingAs($s['desk'])->get(route('app.reservations.show', $s['res']->id))->assertOk()
        ->assertDontSee('data-card-link', false);
});

it('a link that has closed (Stripe pages last a day) is no longer shown to copy', function () {
    $s = dlWorld();
    dlPay($s, '330.00');

    test()->actingAs($s['desk'])->get(route('app.reservations.show', $s['res']->id))->assertSee('data-card-link', false);
    test()->travel(25)->hours();
    test()->actingAs($s['desk'])->get(route('app.reservations.show', $s['res']->id))->assertOk()->assertDontSee('data-card-link', false);
});

// ── 2. Bounded, and only on a ready Stripe account ────────────────────────────────────────────────────────────────────────────

it('⚠️⚠️ BOUNDED: a link for more than is owed is refused; a smaller one is allowed', function () {
    $s = dlWorld();

    dlPay($s, '330.01');
    expect(dlNotice())->toBe(__('php/http/controllers/reservation_folio_action_controller.card_link_over_balance', ['amount' => '€330.00']))
        ->and(dlCardPayments($s))->toBe([]);

    dlPay($s, '100.00');
    expect(dlNotice())->toBe(__('php/http/controllers/reservation_folio_action_controller.card_link_ready'))
        ->and((int) dlCardPayments($s)[0]->amount_minor)->toBe(10000);
});

it('nothing owed → no link', function () {
    $s = dlWorld();
    app(FolioService::class)->recordPayment(Folio::query()->where('reservation_id', $s['res']->id)->firstOrFail(), Money::of(33000, 'EUR'));

    dlPay($s, '10.00');
    expect(dlNotice())->toBe(__('php/http/controllers/reservation_folio_action_controller.card_link_nothing_due'))
        ->and(dlCardPayments($s))->toBe([]);
});

it('⚠️ no Stripe account ready → no link, said plainly, and no page at Stripe', function () {
    $s = dlWorld(cards: false);

    dlPay($s, '330.00');
    expect(dlNotice())->toBe(__('php/http/controllers/reservation_folio_action_controller.card_link_no_stripe'))
        ->and(dlCardPayments($s))->toBe([])
        ->and($s['fake']->checkoutSessions)->toBe([]);
});

it('a link needs payments.record', function () {
    $s = dlWorld();
    $housekeeper = User::factory()->create();
    Membership::create(['organization_id' => $s['org']->id, 'user_id' => $housekeeper->id, 'status' => 'active']);
    grantBackOfficeRole($housekeeper, $s['org'], 'Housekeeping');

    test()->actingAs($housekeeper)->post(route('app.reservations.payment', $s['res']->id), [
        'amount' => '330.00', 'method' => 'card', 'idempotency_key' => 'nonce-hk',
    ])->assertForbidden();
    expect(dlCardPayments($s))->toBe([]);
});

// ── 3. Emailing it to the guest ───────────────────────────────────────────────────────────────────────────────────────────────

it('⚠️ "email the guest": the full balance is emailed with the link as the Pay button', function () {
    Mail::fake();
    $s = dlWorld();

    dlPay($s, '330.00', ['email_guest' => '1']);

    $url = (string) dlCardPayments($s)[0]->metadata['checkout_url'];
    expect(dlNotice())->toContain(__('php/http/controllers/reservation_folio_action_controller.card_link_emailed'));
    Mail::assertSent(PaymentReminderMail::class, fn (PaymentReminderMail $m): bool => $m->hasTo((string) $s['guest']->fresh()->email)
        && $m->paymentLinkUrl === $url && $m->balanceMinor === 33000 && str_contains($m->render(), 'href="'.e($url).'"'));
});

it('⚠️ the ordinary scheduled reminder (no link) still sends its Pay button to the guest portal — never an empty address', function () {
    // ⚠️ Found by mutation R2-DESK-M10: a public `$payUrl` property on the mailable reached the view after the `with` data, so a
    //    null one blanked this button for every scheduled reminder. The property is now named apart; this pins the button.
    $s = dlWorld();

    $html = (new PaymentReminderMail($s['res']->fresh(), 33000))->render();
    expect($html)->toContain('href="'.e(route('guest.payments')).'"')
        ->and($html)->not->toContain('href=""');
});

it('a PART of the balance is not emailed (the email states the full balance) — the link is still made', function () {
    Mail::fake();
    $s = dlWorld();

    dlPay($s, '100.00', ['email_guest' => '1']);

    expect(dlNotice())->toContain(__('php/http/controllers/reservation_folio_action_controller.card_link_email_full_only'))
        ->and(dlCardPayments($s))->toHaveCount(1);
    Mail::assertNotSent(PaymentReminderMail::class);
});

it('a guest with no email address is not emailed — and the desk is told so', function () {
    Mail::fake();
    $s = dlWorld();
    $s['guest']->forceFill(['email' => null])->save();

    dlPay($s, '330.00', ['email_guest' => '1']);
    expect(dlNotice())->toContain(__('php/http/controllers/reservation_folio_action_controller.card_link_email_no_address'));
    Mail::assertNotSent(PaymentReminderMail::class);
});

it('a guest who turned payment emails off is not emailed — and the desk is told so', function () {
    Mail::fake();
    $s = dlWorld();
    GuestEmailPreferences::set($s['guest']->fresh(), 'payment', false);

    dlPay($s, '330.00', ['email_guest' => '1']);
    expect(dlNotice())->toContain(__('php/http/controllers/reservation_folio_action_controller.card_link_email_turned_off'));
    Mail::assertNotSent(PaymentReminderMail::class);
});

it('⚠️ while this server\'s mail is OFF (the log mailer) nothing is sent and the desk is told to send the link itself', function () {
    Mail::fake();
    config(['mail.default' => 'log']);
    $s = dlWorld();

    dlPay($s, '330.00', ['email_guest' => '1']);
    expect(dlNotice())->toContain(__('php/http/controllers/reservation_folio_action_controller.card_link_email_mail_off'));
    Mail::assertNotSent(PaymentReminderMail::class);
});

it('without the tick, nothing is emailed', function () {
    Mail::fake();
    $s = dlWorld();

    dlPay($s, '330.00');
    Mail::assertNotSent(PaymentReminderMail::class);
});

// ── 4. The page the guest returns to ──────────────────────────────────────────────────────────────────────────────────────────

it('the return page says what is known and nothing about any booking — paid, or left without paying', function () {
    test()->get(route('payment-link.return').'?paid=1')->assertOk()
        ->assertSee(__('booking/payment-link.heading_paid'))
        ->assertSee('data-payment-link-return="paid"', false);

    test()->get(route('payment-link.return').'?canceled=1')->assertOk()
        ->assertSee(__('booking/payment-link.heading_canceled'))
        ->assertDontSee(__('booking/payment-link.heading_paid'));
});
