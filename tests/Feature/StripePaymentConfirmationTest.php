<?php

declare(strict_types=1);

use App\Models\Payment;
use App\Models\Reservation;
use App\Payments\Stripe\FakeStripeClient;
use App\Services\FolioService;
use App\Support\Booking\UnpaidBookingRelease;
use App\Support\Reconciliation\BillingReconciler;
use App\Support\Reconciliation\CheckResult;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Release 2 · A4 (2026-12-08) — Stripe's "payment succeeded" is checked against the payment we were waiting for.
 *
 * Before: `payment_intent.succeeded` settled the pending payment whatever Stripe said it took. Now, when the event states an amount
 * or currency that differs from the pending payment's own, nothing is settled: the payment stays `pending` (not counted as paid),
 * `confirmation_mismatch_at` records it, an audit row and a domain event are written once, the delivery is recorded `failed` with the
 * reason and answered 202, the unpaid-booking sweep never releases that booking (the guest paid something), and the reconciliation
 * lists it until a person settles it. The status is also re-read inside a row lock, so a stale copy can never settle twice.
 */

uses(DatabaseTransactions::class);

/** A sellable storefront on the Stripe gateway whose operator can take cards; returns [scenario, Connect account id]. */
function a4World(): array
{
    test()->travelTo('2026-09-01 10:00:00');
    $s = publicPropertyScenario(units: 2);   // two: one test books twice for the same nights
    config(['services.payments.gateway' => 'stripe']);

    return [$s, onboardOrgForCards($s)];
}

/** Book by card through the storefront (2 × 120.00) and return [reservation, its pending payment]. */
function a4BookByCard(array $s): array
{
    $before = Payment::query()->pluck('id')->all();   // the clock is frozen: "the newest" cannot tell two bookings apart
    test()->post("/book/{$s['property']->slug}/checkout", array_merge([
        'room_type_id' => $s['roomType']->id, 'rate_plan_id' => $s['ratePlan']->id,
        'check_in' => '2026-09-02', 'check_out' => '2026-09-04', 'adults' => 2, 'children' => 0,
        'first_name' => 'Ines', 'last_name' => 'Duarte', 'email' => 'ines.'.Str::lower(Str::random(6)).'@example.test',
    ], acceptedTerms($s['property'], '2026-09-02'), checkoutFormToken()))->assertRedirect();
    $payment = Payment::query()->where('status', 'pending')->whereNotIn('id', $before)->sole();

    return [Reservation::query()->findOrFail($payment->reservation_id), $payment];
}

/** POST a signed PaymentIntent event; returns [response, event id]. */
function a4Event(string $type, Payment $payment, array $fields = [], ?string $account = null): array
{
    $connect = $account !== null;
    $event = ['id' => 'evt_a4_'.Str::lower(Str::random(16)), 'type' => $type, 'livemode' => false,
        'data' => ['object' => $fields + ['id' => (string) $payment->gateway_ref, 'object' => 'payment_intent']]]
        + ($connect ? ['account' => $account] : []);
    $raw = json_encode($event, JSON_THROW_ON_ERROR);
    $secret = (string) config($connect ? 'services.stripe.connect_webhook_secret' : 'services.stripe.webhook_secret');
    $path = $connect ? '/webhooks/stripe/connect' : '/webhooks/stripe';

    return [test()->call('POST', $path, [], [], [], ['HTTP_STRIPE_SIGNATURE' => FakeStripeClient::signature($raw, $secret), 'CONTENT_TYPE' => 'application/json'], $raw), $event['id']];
}

function a4Delivery(string $eventId): ?object
{
    return DB::table('webhook_events')->where('source', 'stripe')->where('external_event_id', $eventId)->first();
}

function a4Count(string $table, string $column, string $action, string $paymentId): int
{
    return DB::table($table)->where($column, $action)->where('subject_id', $paymentId)->count();
}

it('⚠️⚠️ a "succeeded" for a DIFFERENT AMOUNT settles nothing — the payment stays pending, flagged, recorded once, answered 202', function () {
    [$s] = a4World();
    [$reservation, $payment] = a4BookByCard($s);
    $expected = (int) $payment->amount_minor;

    /** @var TestResponse $response */
    [$response, $id] = a4Event('payment_intent.succeeded', $payment, ['amount_received' => $expected - 100, 'currency' => 'eur']);
    $response->assertStatus(202)->assertJson(['status' => 'unresolved']);

    $fresh = $payment->fresh();
    expect($fresh->status)->toBe('pending')
        ->and($fresh->confirmation_mismatch_at)->not->toBeNull()
        ->and($fresh->metadata['confirmation_mismatch'])->toEqualCanonicalizing([
            'stated_minor' => $expected - 100, 'stated_currency' => 'EUR', 'expected_minor' => $expected, 'expected_currency' => 'EUR',
        ])
        ->and($reservation->fresh()->payment_status)->not->toBe('paid')
        ->and(a4Delivery($id)->status)->toBe('failed')
        ->and(a4Delivery($id)->error)->toContain('was expected')
        ->and(a4Count('audit_events', 'action', 'payment.confirmation_mismatch', (string) $payment->id))->toBe(1)
        ->and(a4Count('domain_events', 'event_type', 'payment.confirmation_mismatch', (string) $payment->id))->toBe(1)
        ->and(a4Count('domain_events', 'event_type', 'payment.settled', (string) $payment->id))->toBe(0);

    // the same disagreement again (a redelivery, or another event): still refused, and the trail is not written twice
    [$again, $id2] = a4Event('payment_intent.succeeded', $payment, ['amount_received' => $expected - 100, 'currency' => 'eur']);
    $again->assertStatus(202);
    expect($payment->fresh()->status)->toBe('pending')
        ->and(a4Delivery($id2)->status)->toBe('failed')
        ->and(a4Count('audit_events', 'action', 'payment.confirmation_mismatch', (string) $payment->id))->toBe(1);
});

it('⚠️⚠️ a "succeeded" in a DIFFERENT CURRENCY settles nothing; the right currency in Stripe\'s lower case settles', function () {
    [$s] = a4World();
    [, $payment] = a4BookByCard($s);
    $expected = (int) $payment->amount_minor;

    [, $id] = a4Event('payment_intent.succeeded', $payment, ['amount_received' => $expected, 'currency' => 'usd']);
    expect($payment->fresh()->status)->toBe('pending')
        ->and(a4Delivery($id)->error)->toContain('USD');

    [$other, $paidOnce] = a4BookByCard($s);
    [, $ok] = a4Event('payment_intent.succeeded', $paidOnce, ['amount_received' => (int) $paidOnce->amount_minor, 'currency' => 'eur']);
    expect($paidOnce->fresh()->status)->toBe('succeeded')
        ->and($paidOnce->fresh()->confirmation_mismatch_at)->toBeNull()
        ->and(a4Delivery($ok)->status)->toBe('processed')
        ->and($other->fresh()->payment_status)->toBe('paid');
});

it('reads `amount` when the event states no `amount_received`', function () {
    [$s] = a4World();
    [, $payment] = a4BookByCard($s);

    a4Event('payment_intent.succeeded', $payment, ['amount' => (int) $payment->amount_minor + 1]);
    expect($payment->fresh()->status)->toBe('pending')->and($payment->fresh()->confirmation_mismatch_at)->not->toBeNull();
});

it('⚠️ the Connect endpoint applies the same check (a direct charge on the operator\'s account)', function () {
    [$s, $account] = a4World();
    [, $payment] = a4BookByCard($s);

    [$response, $id] = a4Event('payment_intent.succeeded', $payment, ['amount_received' => 1, 'currency' => 'eur'], account: $account);
    $response->assertStatus(202)->assertJson(['status' => 'unresolved']);
    expect($payment->fresh()->status)->toBe('pending')
        ->and(a4Delivery($id)->status)->toBe('failed');

    [, $ok] = a4Event('payment_intent.succeeded', $payment, ['amount_received' => (int) $payment->amount_minor, 'currency' => 'eur'], account: $account);
    expect($payment->fresh()->status)->toBe('succeeded')->and(a4Delivery($ok)->status)->toBe('processed');
});

it('a FAILED payment is never checked — no money moved, so the page is closed whatever amount the event states', function () {
    [$s] = a4World();
    [, $payment] = a4BookByCard($s);

    a4Event('payment_intent.payment_failed', $payment, ['amount_received' => 0, 'currency' => 'usd']);
    expect($payment->fresh()->status)->toBe('failed')->and($payment->fresh()->confirmation_mismatch_at)->toBeNull();
});

it('⚠️⚠️ the unpaid-booking sweep NEVER releases a booking whose payment Stripe confirmed for a different amount', function () {
    [$s] = a4World();
    [$reservation, $payment] = a4BookByCard($s);
    a4Event('payment_intent.succeeded', $payment, ['amount_received' => (int) $payment->amount_minor - 1, 'currency' => 'eur']);

    $this->travel(UnpaidBookingRelease::HOLD_MINUTES + UnpaidBookingRelease::GRACE_MINUTES + 120)->minutes();
    Artisan::call('bookings:release-unpaid');

    expect($reservation->fresh()->status)->toBe('confirmed')
        ->and($payment->fresh()->status)->toBe('pending');
});

it('⚠️ the reconciliation lists every payment Stripe confirmed for a different amount, until it is settled', function () {
    [$s] = a4World();
    [, $payment] = a4BookByCard($s);
    a4Event('payment_intent.succeeded', $payment, ['amount_received' => (int) $payment->amount_minor + 500, 'currency' => 'eur']);

    /** @var CheckResult $check */
    $check = collect(app(BillingReconciler::class)->run())->firstWhere('key', 'payment_confirmation_mismatch');
    $mine = collect($check->disagreements)->firstWhere('subject', (string) $payment->id);
    expect($check->needsStripe)->toBeFalse()
        ->and($mine)->not->toBeNull()
        ->and($mine['detail'])->toContain((string) ((int) $payment->amount_minor + 500))->toContain('settle it by hand');
});

it('⚠️⚠️ the status is re-read inside the row lock — a stale "pending" copy can never settle a payment a second time', function () {
    [$s] = a4World();
    [, $payment] = a4BookByCard($s);
    $stale = Payment::query()->findOrFail($payment->id);   // read while pending

    app(FolioService::class)->settlePayment($payment, 'succeeded');
    expect($stale->status)->toBe('pending');               // the copy still says pending

    app(FolioService::class)->settlePayment($stale, 'failed');
    expect($payment->fresh()->status)->toBe('succeeded')
        ->and(a4Count('domain_events', 'event_type', 'payment.settled', (string) $payment->id))->toBe(1);
});
