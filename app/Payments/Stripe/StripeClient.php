<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use RuntimeException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient as StripeSdk;
use Stripe\Webhook;

/**
 * Real SDK-backed {@see StripeClientInterface}. Config-gated (`services.stripe.fake = false`) and
 * never exercised by the test suite — bound only when explicitly opted in with real keys.
 *
 * Amounts are integer minor units throughout (Stripe's native unit — no float). Confirms intents
 * server-side; a `requires_action` result means SCA/3DS must be completed client-side with the
 * returned client_secret. This class IS exercised only against live Stripe test-mode keys — the
 * deferred payment integration checkpoint (parallel to Channex staging), not by CI.
 */
class StripeClient implements StripeClientInterface
{
    private StripeSdk $sdk;

    public function __construct(
        string $secret,
        private readonly ?string $webhookSecret,
        private readonly ?string $connectWebhookSecret = null,
    ) {
        if ($secret === '') {
            throw new RuntimeException(
                'StripeClient has no API secret (services.stripe.secret) — refusing to go live. '
                .'Set STRIPE_SECRET or keep STRIPE_FAKE=true.'
            );
        }

        $this->sdk = new StripeSdk($secret);
    }

    public function createPaymentIntent(int $amountMinor, string $currency, ?string $paymentMethod, bool $capture, array $metadata = [], ?string $idempotencyKey = null, ?string $connectedAccountId = null): StripeIntent
    {
        $params = [
            'amount' => $amountMinor,
            'currency' => strtolower($currency),
            'capture_method' => $capture ? 'automatic' : 'manual',
            'confirm' => $paymentMethod !== null,
            'metadata' => $metadata,
        ];

        if ($paymentMethod !== null) {
            $params['payment_method'] = $paymentMethod;
            // Do not redirect for 3DS — surface requires_action to the caller instead.
            $params['automatic_payment_methods'] = ['enabled' => true, 'allow_redirects' => 'never'];
        }

        // The deterministic Idempotency-Key: a retry with the same key returns the ORIGINAL intent
        // (Stripe's guarantee) — no second charge.
        $intent = $this->sdk->paymentIntents->create($params, $this->options($idempotencyKey, $connectedAccountId));

        return new StripeIntent(
            (string) $intent->id,
            (string) $intent->status,
            $intent->client_secret !== null ? (string) $intent->client_secret : null,
            (int) $intent->amount,
            strtoupper((string) $intent->currency),
            (bool) $intent->livemode,
        );
    }

    public function capturePaymentIntent(string $intentId, ?int $amountMinor = null, ?string $idempotencyKey = null): StripeIntent
    {
        $params = $amountMinor !== null ? ['amount_to_capture' => $amountMinor] : [];
        $intent = $this->sdk->paymentIntents->capture($intentId, $params, $this->options($idempotencyKey));

        return new StripeIntent((string) $intent->id, (string) $intent->status, livemode: (bool) $intent->livemode);
    }

    public function cancelPaymentIntent(string $intentId): StripeIntent
    {
        $intent = $this->sdk->paymentIntents->cancel($intentId);

        return new StripeIntent((string) $intent->id, (string) $intent->status, livemode: (bool) $intent->livemode);
    }

    public function refund(string $intentId, int $amountMinor, ?string $idempotencyKey = null, ?string $connectedAccountId = null): StripeRefund
    {
        // ⚠️ A refund is created "using your platform's secret key while authenticated as the connected
        //    account" — i.e. the same Stripe-Account header the charge used. It must be the account that
        //    TOOK the charge, or the PaymentIntent does not exist there.
        $refund = $this->sdk->refunds->create([
            'payment_intent' => $intentId,
            'amount' => $amountMinor,
        ], $this->options($idempotencyKey, $connectedAccountId));

        // ⚠️ ADMIN 06 — a Refund is the one Stripe object here that carries NO `livemode` (the SDK declares none): it is
        //    left unknown, and the refund takes the mode of the payment it refunds (FolioService::refundPayment()).
        return new StripeRefund((string) $refund->id, (string) $refund->status, null);
    }

    /**
     * The Stripe request options — the deterministic Idempotency-Key when the caller supplied one.
     *
     * @return array{idempotency_key?: string}
     */
    private function options(?string $idempotencyKey, ?string $connectedAccountId = null): array
    {
        $options = $idempotencyKey !== null && $idempotencyKey !== '' ? ['idempotency_key' => $idempotencyKey] : [];

        // ⚠️⚠️ THE `Stripe-Account` HEADER IS WHAT MAKES A CHARGE *DIRECT*. Stripe: "This header indicates a
        //    direct charge for your connected account." With it, the payment appears in the CONNECTED
        //    account's balance and never in the platform's; refunds and disputes debit that account too.
        //    ⚠️ Passing null is NOT a fallback — it is the platform's own operations (subscriptions,
        //    Connect account management), which are genuinely the platform's.
        if ($connectedAccountId !== null && $connectedAccountId !== '') {
            $options['stripe_account'] = $connectedAccountId;
        }

        return $options;
    }

    public function syncCustomerTaxId(string $customerId, array $taxId): bool
    {
        try {
            // Already on the customer? Nothing to do — and DON'T re-create it: Stripe would happily hold two.
            foreach ($this->sdk->customers->allTaxIds($customerId, ['limit' => 20])->data as $existing) {
                if ((string) $existing->type === $taxId['type'] && (string) $existing->value === $taxId['value']) {
                    return true;
                }

                // A DIFFERENT number is stale — the org corrected it in-app. Remove it, or Stripe may apply the
                // old one and zero-rate against a number the customer no longer claims.
                $this->sdk->customers->deleteTaxId($customerId, (string) $existing->id);
            }

            $this->sdk->customers->createTaxId($customerId, ['type' => $taxId['type'], 'value' => $taxId['value']]);

            return true;
        } catch (InvalidRequestException $e) {
            // ⚠️ THE FAIL-SAFE. Stripe refused the number — so it earns NO zero rating and the customer stays
            // taxable. Deliberately not rethrown: a bad VAT number must not break billing, and an overcharge is
            // recoverable where a wrong zero-rating is a compliance liability. The caller surfaces it.
            return false;
        }
    }

    public function createSubscriptionCheckout(string $priceId, string $successUrl, string $cancelUrl, ?string $customerId, ?string $customerEmail, array $metadata = [], ?string $idempotencyKey = null, int $quantity = 1, bool $prorate = false, bool $automaticTax = false): StripeCheckoutSession
    {
        $params = [
            'mode' => 'subscription',
            // ⚠️ The quantity used to be hardcoded to 1, which silently charged a PER-UNIT plan as if the org
            // ran a single unit. It is now whatever the plan's shape says (Plan::quantityFor()).
            'line_items' => [['price' => $priceId, 'quantity' => max(1, $quantity)]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => $metadata,
            // Propagate the org id onto the SUBSCRIPTION too, so subscription/invoice webhooks resolve the org.
            'subscription_data' => ['metadata' => $metadata]
                // A per-unit subscription bills quantity changes immediately; a flat one has nothing to prorate.
                + ($prorate ? ['proration_behavior' => 'create_prorations'] : []),
        ];
        if ($customerId !== null) {
            $params['customer'] = $customerId;
        } elseif ($customerEmail !== null) {
            $params['customer_email'] = $customerEmail;
        }

        // ⚠️ BILLING PASS 2b — STRIPE TAX. Only an EXCLUSIVE (per-unit) Price needs it: the €9 is pre-tax and
        // Stripe adds the right amount for this customer — including €0 for an EU business under reverse charge.
        // A flat tier is VAT-inclusive, so its total is already final and nothing here applies to it.
        if ($automaticTax) {
            $params['automatic_tax'] = ['enabled' => true];

            // ⚠️ THE INPUTS ARE NOT OPTIONAL. Stripe Tax computes from the customer's COUNTRY and TAX STATUS; with
            // neither it falls back to taxable, which is exactly the wrong answer for a reverse-charge business.
            // So the session must collect both:
            $params['billing_address_collection'] = 'required';
            $params['tax_id_collection'] = ['enabled' => true];

            // ⚠️ And Stripe REJECTS the session outright if an existing customer is passed with automatic_tax on
            // and no `customer_update.address` — the address collected here has to be allowed to land on them.
            if ($customerId !== null) {
                $params['customer_update'] = ['address' => 'auto', 'name' => 'auto'];
            }
        }

        $session = $this->sdk->checkout->sessions->create($params, $this->options($idempotencyKey));

        return new StripeCheckoutSession((string) $session->id, (string) $session->url, null, (bool) $session->livemode, $session->expires_at);
    }

    public function createPaymentCheckout(int $amountMinor, string $currency, string $description, string $successUrl, string $cancelUrl, array $metadata = [], ?string $idempotencyKey = null, ?string $connectedAccountId = null, ?int $expiresAt = null): StripeCheckoutSession
    {
        $session = $this->sdk->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($currency),
                    'unit_amount' => $amountMinor,
                    'product_data' => ['name' => $description],
                ],
            ]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => $metadata,
            // Propagate the metadata onto the PaymentIntent too (reconciliation breadcrumbs).
            'payment_intent_data' => ['metadata' => $metadata],
            // ⚠️ Release 2 · A4 — the guest pays in the FOLIO's currency. Stripe's Adaptive Pricing would let the page charge in
            //    the guest's local currency, and the folio can only record its own; the settlement check would then refuse a
            //    real payment as a mismatch (FolioService::settlePayment). Off, explicitly, whatever the account's default.
            'adaptive_pricing' => ['enabled' => false],
        ] + ($expiresAt !== null ? ['expires_at' => $expiresAt] : []), $this->options($idempotencyKey, $connectedAccountId));

        $paymentIntent = $session->payment_intent;

        return new StripeCheckoutSession((string) $session->id, (string) $session->url, is_string($paymentIntent) ? $paymentIntent : null, (bool) $session->livemode, $session->expires_at);
    }

    public function expireCheckoutSession(string $sessionId, ?string $connectedAccountId = null): string
    {
        try {
            $session = $this->sdk->checkout->sessions->expire($sessionId, [], $this->options(null, $connectedAccountId));

            return (string) $session->status;
        } catch (InvalidRequestException) {
            // 📖 Stripe expires only an `open` page — one already paid or already closed is refused. Read which it is.
            $session = $this->sdk->checkout->sessions->retrieve($sessionId, [], $this->options(null, $connectedAccountId));

            return (string) $session->status === 'complete' ? 'complete' : 'expired';
        }
    }

    public function retrieveCheckoutPage(string $sessionId, ?string $connectedAccountId = null): StripeCheckoutPageState
    {
        $session = $this->sdk->checkout->sessions->retrieve($sessionId, [], $this->options(null, $connectedAccountId));
        $intent = $session->payment_intent ?? null;
        if (is_object($intent)) {
            $intent = $intent->id ?? null;
        }

        return new StripeCheckoutPageState(
            id: (string) $session->id,
            status: is_string($session->status ?? null) ? (string) $session->status : null,
            paymentStatus: is_string($session->payment_status ?? null) ? (string) $session->payment_status : null,
            paymentIntentId: is_string($intent) && $intent !== '' ? $intent : null,
            amountTotal: is_int($session->amount_total ?? null) ? (int) $session->amount_total : null,
            currency: is_string($session->currency ?? null) ? (string) $session->currency : null,
            livemode: is_bool($session->livemode ?? null) ? (bool) $session->livemode : null,
        );
    }

    public function constructWebhookEvent(string $payload, ?string $signatureHeader): StripeEvent
    {
        if (! is_string($this->webhookSecret) || $this->webhookSecret === '' || $signatureHeader === null) {
            throw new RuntimeException('StripeClient: missing webhook secret or signature.');
        }

        // Throws \Stripe\Exception\SignatureVerificationException on a bad signature.
        $event = Webhook::constructEvent($payload, $signatureHeader, $this->webhookSecret);

        return new StripeEvent((string) $event->id, (string) $event->type, $event->toArray());
    }

    public function createConnectAccount(string $email, array $metadata = [], ?string $idempotencyKey = null): StripeConnectAccount
    {
        $account = $this->sdk->accounts->create([
            'type' => 'standard',
            'email' => $email,
            'metadata' => $metadata,
        ], $this->options($idempotencyKey));

        return new StripeConnectAccount((string) $account->id, (bool) $account->payouts_enabled);
    }

    public function retrieveSubscription(string $subscriptionId): ?StripeSubscription
    {
        // ⚠️ Mirrors `retrieveConnectAccount` below: state is read from Stripe on every call, because Stripe
        //    is the source of truth and a stored copy is only ever as fresh as the last event that landed.
        $subscription = $this->sdk->subscriptions->retrieve($subscriptionId);

        $priceIds = [];
        foreach ($subscription->items->data ?? [] as $item) {
            $priceId = $item->price->id ?? null;
            if (is_string($priceId) && $priceId !== '') {
                $priceIds[] = $priceId;
            }
        }

        return new StripeSubscription(
            id: (string) $subscription->id,
            status: is_string($subscription->status ?? null) ? (string) $subscription->status : null,
            customerId: is_string($subscription->customer ?? null) ? (string) $subscription->customer : null,
            currentPeriodEnd: is_int($subscription->current_period_end ?? null) ? (int) $subscription->current_period_end : null,
            priceIds: array_values(array_unique($priceIds)),
            metadata: $subscription->metadata->toArray(),
        );
    }

    public function openInvoiceUrl(string $subscriptionId): ?string
    {
        // 📖 The subscription names its latest invoice; expanded, it carries its status and Stripe's hosted page for paying it.
        $subscription = $this->sdk->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice']]);
        $invoice = $subscription->latest_invoice ?? null;

        if (! is_object($invoice) || ($invoice->status ?? null) !== 'open') {
            return null;
        }
        $url = $invoice->hosted_invoice_url ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function retrieveConnectAccount(string $accountId): StripeConnectAccount
    {
        $account = $this->sdk->accounts->retrieve($accountId);

        // ⚠️ Readiness is read from Stripe on every call — this is the source of truth, not a stored flag.
        return new StripeConnectAccount(
            (string) $account->id,
            (bool) $account->payouts_enabled,
            (bool) $account->charges_enabled,
            (bool) $account->details_submitted,
        );
    }

    public function createConnectAccountLink(string $accountId, string $refreshUrl, string $returnUrl): StripeAccountLink
    {
        $link = $this->sdk->accountLinks->create([
            'account' => $accountId,
            'refresh_url' => $refreshUrl,
            'return_url' => $returnUrl,
            'type' => 'account_onboarding',
        ]);

        return new StripeAccountLink((string) $link->url);
    }

    public function createTransfer(int $amountMinor, string $currency, string $destinationAccountId, array $metadata = [], ?string $idempotencyKey = null): StripeTransfer
    {
        $transfer = $this->sdk->transfers->create([
            'amount' => $amountMinor,
            'currency' => strtolower($currency),
            'destination' => $destinationAccountId,
            'metadata' => $metadata,
        ], $this->options($idempotencyKey));

        return new StripeTransfer((string) $transfer->id, (string) $transfer->destination, (bool) $transfer->livemode);
    }

    public function constructConnectWebhookEvent(string $payload, ?string $signatureHeader): StripeEvent
    {
        if (! is_string($this->connectWebhookSecret) || $this->connectWebhookSecret === '' || $signatureHeader === null) {
            throw new RuntimeException('StripeClient: missing CONNECT webhook secret or signature.');
        }

        $event = Webhook::constructEvent($payload, $signatureHeader, $this->connectWebhookSecret);

        return new StripeEvent((string) $event->id, (string) $event->type, $event->toArray());
    }

    public function updateSubscriptionQuantity(string $subscriptionId, int $quantity, bool $prorate = true, ?string $idempotencyKey = null): void
    {
        $subscription = $this->sdk->subscriptions->retrieve($subscriptionId, []);
        $itemId = (string) ($subscription->items->data[0]->id ?? '');
        if ($itemId === '') {
            throw new RuntimeException("Subscription [{$subscriptionId}] has no item to re-quantify.");
        }

        $this->sdk->subscriptions->update($subscriptionId, [
            'items' => [['id' => $itemId, 'quantity' => max(1, $quantity)]],
            // The ruled behaviour: charge the difference now, not at renewal.
            'proration_behavior' => $prorate ? 'create_prorations' : 'none',
        ], $this->options($idempotencyKey));
    }
}
