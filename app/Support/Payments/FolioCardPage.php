<?php

declare(strict_types=1);

namespace App\Support\Payments;

use App\Models\CheckoutSession;
use App\Models\Folio;
use App\Models\Payment;
use App\Payments\Stripe\StripeClientInterface;
use App\Payments\Stripe\StripeIdempotency;
use App\Services\FolioService;
use App\Support\Money\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⚠️⚠️ RELEASE 2 · A5 + A6 (2026-12-08) — the ONE way a folio's Stripe card page is opened (the storefront and the guest portal).
 *
 * A5 — A FOLIO NEVER HAS TWO PAYABLE PAGES. Under a row lock on the folio:
 *   · an open page for the SAME amount, currency and account, with at least {@see REUSE_MARGIN_MINUTES} left, is reused — a
 *     double-click or a second tab lands on the same page;
 *   · any other open page (another amount, or about to close) is closed at Stripe FIRST; its pending payment is marked failed;
 *   · a page Stripe says was PAID (or one this deployment already heard completed, or a payment Stripe confirmed for a different
 *     amount) means a payment is in flight: no second page opens — {@see FolioCardPageResult::processing()}.
 *   The idempotency key is the new pending payment's own id: stable for that one attempt (a network retry gets the same page) and
 *   never reused with different parameters — the old key (`folio_checkout:<folio>`) was sent again with a new amount or a new
 *   closing time, which real Stripe refuses.
 *
 * A6 — THE PENDING PAYMENT DOES NOT WAIT FOR A PAYMENTINTENT. It is created first ({@see FolioService::startCheckoutPayment()}),
 * its id travels in the page's metadata as `payment_id`, and the webhooks find it by that id and attach the intent when Stripe
 * creates one ({@see FolioService::attachPaymentIntent()}).
 *
 * ⚠️ The Stripe calls run inside the folio lock (the refund path's accepted cost: a lock held across one network call), so a
 *    failure rolls the new pending payment back and nothing half-made is left.
 */
final class FolioCardPage
{
    /** A page with less time left than this is not handed out again: it is closed and a fresh one opened. */
    public const REUSE_MARGIN_MINUTES = 5;

    public function __construct(
        private readonly StripeClientInterface $stripe,
        private readonly FolioService $folios,
    ) {}

    /**
     * @param  array<string, string>  $stripeMetadata  what Stripe keeps on the page and its PaymentIntent (organisation, booking, folio)
     * @param  array<string, mixed>  $paymentMetadata  what the pending payment keeps (its source, the quote …)
     */
    public function open(
        Folio $folio,
        Money $amount,
        string $description,
        string $successUrl,
        string $cancelUrl,
        string $connectedAccountId,
        array $stripeMetadata,
        array $paymentMetadata,
        ?int $expiresAt = null,
    ): FolioCardPageResult {
        return DB::transaction(function () use ($folio, $amount, $description, $successUrl, $cancelUrl, $connectedAccountId, $stripeMetadata, $paymentMetadata, $expiresAt): FolioCardPageResult {
            $locked = Folio::query()->lockForUpdate()->findOrFail($folio->getKey());
            $replacedStorefrontPage = false;

            foreach ($this->pagesInPlay($locked) as [$payment, $page]) {
                if ($payment->confirmation_mismatch_at !== null || $page?->completed_at !== null) {
                    return FolioCardPageResult::processing();   // money in flight, or a person must decide (A4)
                }

                $url = data_get($payment->metadata, 'checkout_url');
                if ($page !== null && $page->expired_at === null && is_string($url) && $url !== ''
                    && $this->sameCharge($payment, $amount, $connectedAccountId) && $this->hasTimeLeft($page)) {
                    return FolioCardPageResult::page($url, $payment);
                }

                if ($page === null || $page->expired_at === null) {
                    $status = $this->stripe->expireCheckoutSession((string) data_get($payment->metadata, 'checkout_session_id'), $payment->stripe_account_id);
                    if ($status === 'complete') {
                        return FolioCardPageResult::processing();   // paid at Stripe before we could close it — its events are on the way
                    }
                    $page?->forceFill(['expired_at' => now()])->save();
                }
                $this->folios->settlePayment($payment, 'failed');   // closed unpaid: never counted
                $replacedStorefrontPage = $replacedStorefrontPage || data_get($payment->metadata, 'source') === 'storefront';
            }

            // ⚠️ VY-23 — a storefront booking whose page is replaced (the guest paying from the portal) stays a storefront booking:
            //    if the new page closes unpaid too, the unpaid-booking sweep still releases it. Where it was opened is kept beside.
            if ($replacedStorefrontPage) {
                $paymentMetadata = ['source' => 'storefront', 'opened_from' => $paymentMetadata['source'] ?? null] + $paymentMetadata;
            }

            $payment = $this->folios->startCheckoutPayment($locked, $amount, $paymentMetadata, $connectedAccountId);

            $session = $this->stripe->createPaymentCheckout(
                amountMinor: $amount->amountMinor(),
                currency: $amount->currency(),
                description: $description,
                successUrl: $successUrl,
                cancelUrl: $cancelUrl,
                metadata: $stripeMetadata + ['payment_id' => (string) $payment->getKey()],
                idempotencyKey: StripeIdempotency::keyFor('folio_checkout', (string) $payment->getKey()),
                connectedAccountId: $connectedAccountId,
                expiresAt: $expiresAt,
            );

            $this->folios->attachCheckoutPage($payment, $session);

            return FolioCardPageResult::page($session->url, $payment);
        });
    }

    /**
     * Release 2 · A8 — the folio's card page that can still be paid, for the desk to show and copy (read only, no lock): its
     * address, amount and closing time. Null when there is none — no pending page, a page that has closed or completed, or one
     * held for a person to settle (A4). The page shown is the one {@see open()} would hand out again for the same amount.
     *
     * @return array{url: string, amount_minor: int, currency: string, expires_at: Carbon, source: ?string}|null
     */
    public function openPage(Folio $folio): ?array
    {
        foreach ($this->pagesInPlay($folio) as [$payment, $page]) {
            $url = data_get($payment->metadata, 'checkout_url');
            if ($page === null || $page->expired_at !== null || $page->completed_at !== null || $payment->confirmation_mismatch_at !== null
                || ! is_string($url) || $url === '' || ! $page->expires_at instanceof Carbon || ! $page->expires_at->isFuture()) {
                continue;
            }
            $source = data_get($payment->metadata, 'source');

            return [
                'url' => $url,
                'amount_minor' => (int) $payment->amount_minor,
                'currency' => (string) $payment->currency,
                'expires_at' => $page->expires_at,
                'source' => is_string($source) ? $source : null,
            ];
        }

        return null;
    }

    /**
     * The folio's pending card payments that wait on a Stripe page, each with its recorded page (null if never recorded).
     *
     * @return list<array{0: Payment, 1: ?CheckoutSession}>
     */
    private function pagesInPlay(Folio $folio): array
    {
        $pending = Payment::query()->where('folio_id', $folio->getKey())
            ->where('gateway', 'stripe')->where('type', 'payment')->where('status', 'pending')
            ->whereNotNull('metadata->checkout_session_id')
            ->orderBy('processed_at')->get();

        $inPlay = [];
        foreach ($pending as $payment) {
            $page = CheckoutSession::query()->where('stripe_session_id', (string) data_get($payment->metadata, 'checkout_session_id'))->first();
            $inPlay[] = [$payment, $page];
        }

        return $inPlay;
    }

    private function sameCharge(Payment $payment, Money $amount, string $connectedAccountId): bool
    {
        return (int) $payment->amount_minor === $amount->amountMinor()
            && strtoupper((string) $payment->currency) === strtoupper($amount->currency())
            && (string) $payment->stripe_account_id === $connectedAccountId;
    }

    private function hasTimeLeft(CheckoutSession $page): bool
    {
        $closes = $page->expires_at instanceof Carbon ? $page->expires_at : null;

        return $closes !== null && $closes->greaterThan(now()->addMinutes(self::REUSE_MARGIN_MINUTES));
    }
}
