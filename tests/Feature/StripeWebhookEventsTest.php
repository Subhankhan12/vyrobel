<?php

declare(strict_types=1);

use App\Payments\Stripe\FakeStripeClient;
use App\Payments\Stripe\StripeWebhookEvents;
use App\Services\BillingWebhookService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Release 2 · A10 — `stripe:setup` subscribes the two webhook endpoints to StripeWebhookEvents and `stripe:preflight` checks Stripe still
// sends them. The lists must be exactly what the receivers act on: a type listed but not handled would be sent and dropped; a type
// handled but not listed would never be sent. Every listed type is posted to its receiver here; none may come back "an event type this
// deployment does not act on" — and a type nobody handles must (the control, so the test can see the difference).

uses(DatabaseTransactions::class);

const WE_NOT_ACTED_ON = 'an event type this deployment does not act on';

// the platform receiver's payment path answers THIS for a payment_intent.* / charge.* event about a payment it does not know. ⚠️ Until
//    2026-12-11 (D-WEBHOOK-UNKNOWN-TYPE-REASON) every OTHER type whose object carried an id fell into that path too and was recorded with
//    this reason — false: it sent a reader looking for a deleted organisation. Kept in the list below so a type that falls in again reds.
const WE_NO_PAYMENT = 'a payment this deployment has no record of — its organisation may have been deleted';

/** Post a signed event of this type; the reason it was recorded with (null = acted on without a problem). */
function weReason(string $path, string $type, ?string $account = null): ?string
{
    $id = 'evt_we_'.Str::lower(Str::random(16));
    $object = match (true) {
        str_starts_with($type, 'payment_intent.') => ['id' => 'pi_we_'.Str::random(8), 'object' => 'payment_intent', 'amount_received' => 100, 'currency' => 'eur'],
        str_starts_with($type, 'refund.') => ['id' => 're_we_'.Str::random(8), 'object' => 'refund', 'status' => 'succeeded'],
        str_starts_with($type, 'checkout.session.') => ['id' => 'cs_we_'.Str::random(8), 'object' => 'checkout.session', 'mode' => 'payment'],
        str_starts_with($type, 'charge.dispute.') => ['id' => 'dp_we_'.Str::random(8), 'object' => 'dispute', 'payment_intent' => 'pi_we_'.Str::random(8), 'status' => 'needs_response'],
        str_starts_with($type, 'customer.subscription.') => ['id' => 'sub_we_'.Str::random(8), 'object' => 'subscription', 'customer' => 'cus_we_x', 'status' => 'active'],
        str_starts_with($type, 'invoice.') => ['id' => 'in_we_'.Str::random(8), 'object' => 'invoice', 'customer' => 'cus_we_x', 'subscription' => 'sub_we_x'],
        str_starts_with($type, 'transfer.') => ['id' => 'tr_we_'.Str::random(8), 'object' => 'transfer'],
        $type === 'account.updated' => ['id' => (string) $account, 'object' => 'account', 'charges_enabled' => true],
        default => ['id' => 'cus_we_'.Str::random(8), 'object' => 'customer'],
    };
    $event = ['id' => $id, 'type' => $type, 'livemode' => false, 'account' => $account, 'created' => now()->timestamp, 'data' => ['object' => $object]];
    $raw = json_encode($event, JSON_THROW_ON_ERROR);
    $secret = (string) config($path === '/webhooks/stripe/connect' ? 'services.stripe.connect_webhook_secret' : 'services.stripe.webhook_secret');

    $response = test()->call('POST', $path, [], [], [], ['HTTP_STRIPE_SIGNATURE' => FakeStripeClient::signature($raw, $secret), 'CONTENT_TYPE' => 'application/json'], $raw);
    expect($response->getStatusCode())->toBeLessThan(500, "{$type} → {$response->getStatusCode()}");

    return DB::table('webhook_events')->where('source', 'stripe')->where('external_event_id', $id)->value('error');
}

it('every event type the platform endpoint is sent is one its receiver acts on — and billing\'s own list is all in it', function () {
    foreach (StripeWebhookEvents::ACCOUNT as $type) {
        $notHandled = str_starts_with($type, 'payment_intent.') ? [WE_NOT_ACTED_ON] : [WE_NOT_ACTED_ON, WE_NO_PAYMENT];
        expect(in_array(weReason('/webhooks/stripe', $type), $notHandled, true))->toBeFalse($type);
    }
    // the control — and the exact reason: a type nobody handles is "not acted on", never "a payment … may have been deleted"
    expect(weReason('/webhooks/stripe', 'customer.created'))->toBe(WE_NOT_ACTED_ON)
        ->and(weReason('/webhooks/stripe', 'product.updated'))->toBe(WE_NOT_ACTED_ON);
    // …while a charge's event, whose object names its intent, still takes the payment path
    expect(weReason('/webhooks/stripe', 'charge.succeeded'))->toBe(WE_NO_PAYMENT);

    $billing = (new ReflectionClassConstant(BillingWebhookService::class, 'HANDLED'))->getValue();
    expect(array_diff($billing, StripeWebhookEvents::ACCOUNT))->toBe([]);
});

it('every event type the Connect endpoint is sent is one its receiver acts on', function () {
    $s = seedScenario(1);
    $account = onboardOrgForCards($s);

    foreach (StripeWebhookEvents::CONNECT as $type) {
        expect(weReason('/webhooks/stripe/connect', $type, $account))->not->toBe(WE_NOT_ACTED_ON, $type);
    }
    expect(weReason('/webhooks/stripe/connect', 'customer.created', $account))->toBe(WE_NOT_ACTED_ON);   // the control
});

it('the two lists are the ruled ones — a type added to a receiver must be added here AND to its list, or Stripe never sends it', function () {
    expect(StripeWebhookEvents::ACCOUNT)->toBe([
        'checkout.session.completed', 'checkout.session.expired',
        'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted',
        'invoice.paid', 'invoice.payment_failed',
        'payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled',
        'refund.updated', 'refund.failed',
        'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed',
    ])->and(StripeWebhookEvents::CONNECT)->toBe([
        'account.updated', 'transfer.created', 'transfer.updated',
        'checkout.session.completed', 'checkout.session.expired',
        'payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled',
        'refund.updated', 'refund.failed',
        'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed',
    ]);
});
