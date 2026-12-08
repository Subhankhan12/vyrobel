<?php

declare(strict_types=1);

use App\Models\CheckoutSession;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Payments\Stripe\FakeStripeClient;
use App\Payments\Stripe\StripeClientInterface;
use App\Services\FolioService;
use App\Support\Booking\UnpaidBookingRelease;
use App\Support\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Release 2 · A5 + A6 (2026-12-08) — a folio's Stripe card page (App\Support\Payments\FolioCardPage).
 *
 * A6 (D-VY23-PI-AT-CREATION): real Stripe names NO PaymentIntent when a Checkout page is created. The storefront then sent the guest
 * to "pay on arrival" without saying so, and the guest portal refused every payment. The fake behaved like old Stripe and hid it.
 * Here the fake behaves like Stripe ($paymentIntentAtCreation = false): the pending payment is created first, its id rides in the
 * page's metadata, and the webhooks find it — by the intent's event (from the same Stripe account only) or by the completed page.
 *
 * A5: a folio never has two payable pages — the same balance reuses the open page; a changed balance closes the old page at Stripe
 * first; a page already paid opens nothing new. The idempotency key is the pending payment's own id (no reuse with new parameters).
 */

uses(DatabaseTransactions::class);

function a5Fake(): FakeStripeClient
{
    /** @var FakeStripeClient $fake */
    $fake = app(StripeClientInterface::class);
    $fake->paymentIntentAtCreation = false;   // ⚠️ like real Stripe

    return $fake;
}

/** A storefront on the Stripe gateway whose operator can take cards (two units: some tests book twice). */
function a5Storefront(): array
{
    test()->travelTo('2026-09-01 10:00:00');
    $s = publicPropertyScenario(units: 2);
    config(['services.payments.gateway' => 'stripe']);
    $s['account'] = onboardOrgForCards($s);

    return $s;
}

/** Book by card through the storefront (2 × 120.00); returns [response, reservation, pending payment]. */
function a5BookByCard(array $s): array
{
    $before = Payment::query()->pluck('id')->all();
    $response = test()->post("/book/{$s['property']->slug}/checkout", array_merge([
        'room_type_id' => $s['roomType']->id, 'rate_plan_id' => $s['ratePlan']->id,
        'check_in' => '2026-09-02', 'check_out' => '2026-09-04', 'adults' => 2, 'children' => 0,
        'first_name' => 'Noor', 'last_name' => 'Haddad', 'email' => 'noor.'.Str::lower(Str::random(6)).'@example.test',
    ], acceptedTerms($s['property'], '2026-09-02'), checkoutFormToken()));
    $payment = Payment::query()->whereNotIn('id', $before)->where('status', 'pending')->first();

    return [$response, $payment === null ? null : Reservation::query()->find($payment->reservation_id), $payment];
}

/** The guest of a reservation, able to use the portal. */
function a5Guest(Reservation $reservation): Guest
{
    $guest = Guest::query()->findOrFail($reservation->lead_guest_id);
    $guest->forceFill(['email_verified_at' => now()])->save();

    return $guest;
}

function a5Folio(Reservation $reservation): Folio
{
    return Folio::query()->where('reservation_id', $reservation->getKey())->firstOrFail();
}

/** POST a signed event to the Connect endpoint on behalf of a connected account; returns [response, event id]. */
function a5Connect(string $type, array $object, string $account): array
{
    $event = ['id' => 'evt_a5_'.Str::lower(Str::random(16)), 'type' => $type, 'livemode' => false, 'account' => $account, 'data' => ['object' => $object]];
    $raw = json_encode($event, JSON_THROW_ON_ERROR);
    $sig = FakeStripeClient::signature($raw, (string) config('services.stripe.connect_webhook_secret'));

    return [test()->call('POST', '/webhooks/stripe/connect', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $raw), $event['id']];
}

/** The PaymentIntent's "succeeded", as Stripe sends it for a page the payment opened (its metadata, its amount). */
function a5IntentSucceeded(Payment $payment, string $account, ?string $intent = null, ?string $paymentId = null): TestResponse
{
    $sessionId = (string) data_get($payment->metadata, 'checkout_session_id');
    $intent ??= (string) a5Fake()->checkoutSessions[$sessionId]['payment_intent'];

    return a5Connect('payment_intent.succeeded', [
        'id' => $intent, 'object' => 'payment_intent', 'amount_received' => (int) $payment->amount_minor, 'currency' => 'eur',
        'metadata' => ['organization_id' => (string) $payment->organization_id, 'payment_id' => $paymentId ?? (string) $payment->getKey()],
    ], $account)[0];
}

function a5Settled(string $paymentId): int
{
    return DB::table('domain_events')->where('event_type', 'payment.settled')->where('subject_id', $paymentId)->count();
}

it('⚠️⚠️ D-VY23-PI-AT-CREATION: with Stripe\'s real page (no intent yet) the storefront still sends the guest to pay by card', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [$response, $reservation, $payment] = a5BookByCard($s);

    expect($response->headers->get('Location'))->toContain('checkout.stripe.test')   // not the confirmation page ("pay on arrival")
        ->and($payment)->not->toBeNull()
        ->and($payment->gateway_ref)->toBeNull()
        ->and($payment->metadata['source'])->toBe('storefront')
        ->and($payment->metadata['checkout_url'])->toBe($response->headers->get('Location'));

    $sessionId = (string) $payment->metadata['checkout_session_id'];
    expect($fake->checkoutSessions[$sessionId]['metadata']['payment_id'])->toBe((string) $payment->id)
        ->and($fake->idempotency)->toHaveKey('folio_checkout:'.$payment->id);   // the key is the pending payment's own id

    // the guest pays: Stripe creates the intent now, and its event names our payment id
    a5IntentSucceeded($payment, $s['account'])->assertStatus(202);

    $fresh = $payment->fresh();
    expect($fresh->status)->toBe('succeeded')
        ->and($fresh->gateway_ref)->toBe($fake->checkoutSessions[$sessionId]['payment_intent'])
        ->and($reservation->fresh()->payment_status)->toBe('paid');
});

it('⚠️⚠️ D-VY23-PI-AT-CREATION: the guest portal starts a card payment with Stripe\'s real page', function () {
    a5Fake();
    $s = a5Storefront();
    [, $reservation, $storefront] = a5BookByCard($s);
    a5Connect('checkout.session.expired', ['id' => (string) $storefront->metadata['checkout_session_id'], 'object' => 'checkout.session', 'mode' => 'payment',
        'metadata' => ['organization_id' => (string) $reservation->organization_id, 'reservation_id' => (string) $reservation->id]], $s['account']);
    expect($reservation->fresh()->status)->toBe('cancelled');   // VY-23 as before: the storefront page expired unpaid

    // a fresh booking paid from the portal
    [, $booking, $page] = a5BookByCard($s);
    app(FolioService::class)->postCharge(a5Folio($booking), 'manual', 'Late check-out', Money::of(2500, 'EUR'));

    $response = test()->actingAs(a5Guest($booking), 'guest')->post("/guest/payments/{$booking->id}/pay");
    expect($response->headers->get('Location'))->toContain('checkout.stripe.test')
        ->and(session('pay_error'))->toBeNull()
        ->and($page->fresh()->status)->toBe('failed');   // the storefront page was replaced, not left payable
});

it('⚠️⚠️ a completed, PAID page settles the payment by itself; the intent\'s own event that follows changes nothing', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [, $reservation, $payment] = a5BookByCard($s);
    $sessionId = (string) $payment->metadata['checkout_session_id'];
    $intent = (string) $fake->checkoutSessions[$sessionId]['payment_intent'];

    [$response] = a5Connect('checkout.session.completed', [
        'id' => $sessionId, 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid', 'payment_intent' => $intent,
        'amount_total' => (int) $payment->amount_minor, 'currency' => 'eur', 'metadata' => ['organization_id' => (string) $payment->organization_id],
    ], $s['account']);
    $response->assertStatus(202);

    expect($payment->fresh()->status)->toBe('succeeded')
        ->and($payment->fresh()->gateway_ref)->toBe($intent)
        ->and($reservation->fresh()->payment_status)->toBe('paid')
        ->and(CheckoutSession::query()->where('stripe_session_id', $sessionId)->value('completed_at'))->not->toBeNull();

    a5IntentSucceeded($payment, $s['account'])->assertStatus(202);
    expect(a5Settled((string) $payment->id))->toBe(1);
});

it('⚠️ a completed page that is not paid yet (a bank debit) ties its intent and settles nothing', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [, , $payment] = a5BookByCard($s);
    $sessionId = (string) $payment->metadata['checkout_session_id'];

    a5Connect('checkout.session.completed', [
        'id' => $sessionId, 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'unpaid',
        'payment_intent' => (string) $fake->checkoutSessions[$sessionId]['payment_intent'], 'amount_total' => (int) $payment->amount_minor, 'currency' => 'eur',
    ], $s['account']);

    expect($payment->fresh()->status)->toBe('pending')->and($payment->fresh()->gateway_ref)->not->toBeNull();
});

it('⚠️⚠️ an intent on ANOTHER operator\'s Stripe account that names our payment id settles nothing', function () {
    a5Fake();
    $victim = a5Storefront();
    [, , $payment] = a5BookByCard($victim);
    $other = publicPropertyScenario(units: 1);
    $otherAccount = onboardOrgForCards($other);   // a known account, so the gate lets the event through to the lookup

    a5IntentSucceeded($payment, $otherAccount, intent: 'pi_a5_foreign_'.Str::random(8))->assertStatus(202);

    expect($payment->fresh()->status)->toBe('pending')->and($payment->fresh()->gateway_ref)->toBeNull();
});

it('⚠️⚠️ A5: a second press for the same balance goes to the SAME page — one pending payment, one Stripe page', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [, $booking, $storefrontPage] = a5BookByCard($s);
    $guest = a5Guest($booking);
    $pages = count($fake->checkoutSessions);

    $first = test()->actingAs($guest, 'guest')->post("/guest/payments/{$booking->id}/pay")->headers->get('Location');
    $second = test()->actingAs($guest, 'guest')->post("/guest/payments/{$booking->id}/pay")->headers->get('Location');

    expect($second)->toBe($first)
        ->and($first)->toBe($storefrontPage->metadata['checkout_url'])   // the storefront's page, still open, same balance
        ->and(count($fake->checkoutSessions))->toBe($pages)
        ->and(Payment::query()->where('folio_id', a5Folio($booking)->id)->where('status', 'pending')->count())->toBe(1);
});

it('⚠️⚠️ A5: when the balance changes, the old page is CLOSED at Stripe before a new one opens', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [, $booking, $old] = a5BookByCard($s);
    app(FolioService::class)->postCharge(a5Folio($booking), 'manual', 'Late check-out', Money::of(2500, 'EUR'));

    $location = test()->actingAs(a5Guest($booking), 'guest')->post("/guest/payments/{$booking->id}/pay")->headers->get('Location');

    $oldSession = (string) $old->metadata['checkout_session_id'];
    $new = Payment::query()->where('folio_id', a5Folio($booking)->id)->where('status', 'pending')->sole();
    expect($fake->expiredCheckouts)->toContain($oldSession)
        ->and($old->fresh()->status)->toBe('failed')
        ->and(CheckoutSession::query()->where('stripe_session_id', $oldSession)->value('expired_at'))->not->toBeNull()
        ->and($location)->toBe($new->metadata['checkout_url'])->not->toBe($old->metadata['checkout_url'])
        ->and((int) $new->amount_minor)->toBe((int) $old->amount_minor + 2500)
        // VY-23 — still a storefront booking: if this page closes unpaid too, the sweep releases it
        ->and($new->metadata['source'])->toBe('storefront')->and($new->metadata['opened_from'])->toBe('guest_checkout');

    // the OLD page's expiry arriving later releases nothing — its payment is no longer pending
    a5Connect('checkout.session.expired', ['id' => $oldSession, 'object' => 'checkout.session', 'mode' => 'payment',
        'metadata' => ['organization_id' => (string) $booking->organization_id, 'reservation_id' => (string) $booking->id]], $s['account']);
    expect($booking->fresh()->status)->toBe('confirmed');
});

it('⚠️⚠️ A5: a page PAID at Stripe before it could be closed opens nothing new — the guest is told it is processing', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [, $booking, $paid] = a5BookByCard($s);
    $fake->completeCheckout((string) $paid->metadata['checkout_session_id']);   // paid; its events not here yet
    app(FolioService::class)->postCharge(a5Folio($booking), 'manual', 'Late check-out', Money::of(2500, 'EUR'));
    $pages = count($fake->checkoutSessions);

    $response = test()->actingAs(a5Guest($booking), 'guest')->post("/guest/payments/{$booking->id}/pay");

    $response->assertRedirect(route('guest.payments'))->assertSessionHas('pay_notice');
    expect(count($fake->checkoutSessions))->toBe($pages)
        ->and($paid->fresh()->status)->toBe('pending')
        ->and(Payment::query()->where('folio_id', a5Folio($booking)->id)->count())->toBe(1);
});

it('⚠️ A5: a page about to close is not handed out again — it is closed and a fresh one opened', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [, $booking, $old] = a5BookByCard($s);   // the storefront page closes 31 minutes after it opened

    $this->travel(UnpaidBookingRelease::HOLD_MINUTES - 2)->minutes();
    $location = test()->actingAs(a5Guest($booking), 'guest')->post("/guest/payments/{$booking->id}/pay")->headers->get('Location');

    expect($location)->not->toBe($old->metadata['checkout_url'])
        ->and($fake->expiredCheckouts)->toContain((string) $old->metadata['checkout_session_id']);
});

it('⚠️ VY-23 holds across a replaced page: a storefront booking paid from neither page is still released', function () {
    a5Fake();
    $s = a5Storefront();
    [, $booking] = a5BookByCard($s);
    app(FolioService::class)->postCharge(a5Folio($booking), 'manual', 'Late check-out', Money::of(2500, 'EUR'));
    test()->actingAs(a5Guest($booking), 'guest')->post("/guest/payments/{$booking->id}/pay");   // a 24-hour portal page

    $this->travel(25)->hours();
    Artisan::call('bookings:release-unpaid');

    expect($booking->fresh()->status)->toBe('cancelled');
});

it('⚠️ A5: a page Stripe already reported COMPLETE (a bank debit still clearing) opens nothing new', function () {
    $fake = a5Fake();
    $s = a5Storefront();
    [, $booking, $payment] = a5BookByCard($s);
    $sessionId = (string) $payment->metadata['checkout_session_id'];
    a5Connect('checkout.session.completed', ['id' => $sessionId, 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'unpaid',
        'payment_intent' => (string) $fake->checkoutSessions[$sessionId]['payment_intent'], 'amount_total' => (int) $payment->amount_minor, 'currency' => 'eur'], $s['account']);
    $pages = count($fake->checkoutSessions);

    test()->actingAs(a5Guest($booking), 'guest')->post("/guest/payments/{$booking->id}/pay")->assertSessionHas('pay_notice');

    expect(count($fake->checkoutSessions))->toBe($pages)->and($fake->expiredCheckouts)->toBe([]);
});

it('⚠️ A6: our id does not reach a payment already tied to another intent — the lookup refuses it', function () {
    a5Fake();
    $s = a5Storefront();
    [, , $payment] = a5BookByCard($s);
    app(FolioService::class)->attachPaymentIntent($payment, 'pi_a5_first_'.Str::random(8));

    [$response, $id] = a5Connect('payment_intent.succeeded', [
        'id' => 'pi_a5_second_'.Str::random(8), 'object' => 'payment_intent', 'amount_received' => (int) $payment->amount_minor, 'currency' => 'eur',
        'metadata' => ['organization_id' => (string) $payment->organization_id, 'payment_id' => (string) $payment->getKey()],
    ], $s['account']);
    $response->assertStatus(202);

    expect($payment->fresh()->status)->toBe('pending')
        ->and((string) $payment->fresh()->gateway_ref)->toStartWith('pi_a5_first_')
        ->and(DB::table('webhook_events')->where('external_event_id', $id)->value('error'))->toContain('has no record of');
});

it('⚠️ A6: a completed page naming ANOTHER intent than the one its payment is tied to settles nothing', function () {
    a5Fake();
    $s = a5Storefront();
    [, , $payment] = a5BookByCard($s);
    app(FolioService::class)->attachPaymentIntent($payment, 'pi_a5_first_'.Str::random(8));

    [$response, $id] = a5Connect('checkout.session.completed', ['id' => (string) $payment->metadata['checkout_session_id'], 'object' => 'checkout.session',
        'mode' => 'payment', 'payment_status' => 'paid', 'payment_intent' => 'pi_a5_other_'.Str::random(8),
        'amount_total' => (int) $payment->amount_minor, 'currency' => 'eur'], $s['account']);

    $response->assertStatus(202)->assertJson(['status' => 'unresolved']);
    expect($payment->fresh()->status)->toBe('pending')
        ->and(DB::table('webhook_events')->where('external_event_id', $id)->value('error'))->toContain('already tied to another');
});
