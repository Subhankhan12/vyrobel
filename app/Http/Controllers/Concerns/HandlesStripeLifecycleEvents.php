<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Exceptions\Folio\PaymentConfirmationMismatchException;
use App\Models\Payment;
use App\Models\PaymentDispute;
use App\Models\WebhookEvent;
use App\Payments\Stripe\StripeEvent;
use App\Payments\Stripe\StripeWebhookGate;
use App\Services\FolioService;
use App\Support\Billing\CheckoutSessions;
use App\Support\Booking\UnpaidBookingRelease;
use App\Support\Tenancy\TenantContext;
use App\Support\Webhooks\WebhookEventClaim;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * ⚠️⚠️ ADMIN 06 — what BOTH Stripe receivers do with an event that is not simply applied, in ONE place.
 *
 *   · A correctly signed event this deployment cannot place — its payment, refund, payout, owner or organisation no
 *     longer exists (a DISPUTE can arrive months after the charge, long after a deletion), or a type it does not act
 *     on — is RECORDED with the reason and answered 202. Never a 5xx (Stripe would retry it for days into a poison
 *     message), never a crash, never silently dropped: every such event used to be answered `202 ignored` with no
 *     trace at all, except the billing events.
 *   · A Checkout page closing (`checkout.session.completed` / `.expired`) closes its recorded session, so a deletion
 *     stops refusing on it (KNOWN-LIMITS L19).
 *   · A card DISPUTE (`charge.dispute.*`) is recorded by its own id ({@see PaymentDispute}), so a deletion refuses
 *     while any is open.
 *
 * The using controller supplies `once(StripeEvent, Closure): JsonResponse` — the ONE idempotency rule.
 */
trait HandlesStripeLifecycleEvents
{
    private function unresolved(StripeEvent $event, TenantContext $tenant, string $reason, bool $routine = false): JsonResponse
    {
        // `failed` only where the event shows it was OURS — it names an organisation (every object the app creates at
        // Stripe carries `metadata.organization_id`) or it is a dispute (always someone's money). Anything else — a
        // subscription invoice's PaymentIntent, an operator account's update, a type the app does not act on — is
        // recorded `ignored`, with the same reason, so the reconciliation's list stays a list of real problems.
        // ⚠️ REVIEW 2 (D-R2-1) + REVIEW 3: `$routine` — the caller KNOWS it is nothing to act on: an EXISTING operator's
        // own Connect account, which carries its organisation's id too (a card charge re-reads the account from Stripe).
        // Recording each of its updates `failed` turned the daily reconciliation red the moment any operator onboarded.
        // Only that case: an account update naming an organisation that is GONE stays `failed` — a deleted customer's
        // account still attached to the platform is a real problem.
        $ours = ! $routine && ($event->metadataOrganizationId() !== null || str_starts_with($event->type, 'charge.dispute.'));
        $tenant->runAsSuperAdmin(fn () => WebhookEventClaim::recordUnresolved(
            source: 'stripe',
            externalEventId: $event->id,
            eventType: $event->type,
            payload: $event->payload,
            reason: $reason,
            status: $ours ? WebhookEvent::STATUS_FAILED : WebhookEvent::STATUS_IGNORED,
        ));

        return response()->json(['status' => 'unresolved'], 202);
    }

    /**
     * ⚠️ Release 2 · A3 (2026-12-08) — before ANY handler: an event this endpoint must not act on ({@see StripeWebhookGate}: the
     * other Stripe mode, a connected account at the account endpoint, an unknown one at the Connect endpoint) is recorded
     * `failed` with its reason and answered 202 — a wiring problem is a real one, and a 5xx would make Stripe retry it for days.
     */
    private function refusedByGate(StripeEvent $event, TenantContext $tenant, bool $connectEndpoint): ?JsonResponse
    {
        $reason = StripeWebhookGate::refusal($event, $connectEndpoint, $tenant);
        if ($reason === null) {
            return null;
        }

        $tenant->runAsSuperAdmin(fn () => WebhookEventClaim::recordUnresolved(
            source: 'stripe',
            externalEventId: $event->id,
            eventType: $event->type,
            payload: $event->payload,
            reason: $reason,
            status: WebhookEvent::STATUS_FAILED,
        ));

        return response()->json(['status' => 'unresolved'], 202);
    }

    /**
     * Settle a pending card payment from a PaymentIntent event, once — with what Stripe says it took (Release 2 · A4).
     *
     * ⚠️ A payment Stripe confirmed for a different amount or currency is NOT settled ({@see FolioService::settlePayment()}):
     *    the claim has already recorded this delivery `failed` with the reason when the exception reaches here, and it is
     *    answered 202 — a 5xx would make Stripe retry the same disagreement for days. Both receivers settle through here.
     */
    private function settlePaymentFromEvent(StripeEvent $event, Payment $payment, string $toStatus, FolioService $folios): JsonResponse
    {
        try {
            return $this->once($event, function () use ($event, $payment, $toStatus, $folios): void {
                // ⚠️ Release 2 · A6 — a payment found by its own id (it waited for Stripe to create the intent) is tied to it first
                $intent = $event->paymentIntentId();
                if ($intent !== null && ! $folios->attachPaymentIntent($payment, $intent)) {
                    throw PaymentConfirmationMismatchException::otherIntent((string) $payment->getKey(), $intent);
                }

                $folios->settlePayment($payment, $toStatus, $event->livemode(), $event->amountReceived(), $event->objectField('currency'));
            });
        } catch (PaymentConfirmationMismatchException) {
            return response()->json(['status' => 'unresolved'], 202);
        }
    }

    /**
     * ⚠️ Release 2 · A6 — the pending card payment a PaymentIntent event is about: by the intent itself, or — for a payment that
     * waited for Stripe to create its intent (a Checkout page names none at creation) — by our own `payment_id` in the intent's
     * metadata. That second way is taken only for a Stripe card payment tied to no intent yet, and only when the event comes from
     * the SAME Stripe account the payment was charged on (none, for the platform's own): metadata is written by whoever creates
     * the intent, so an operator's own account must never be able to settle another organisation's payment. Super-admin read —
     * the webhook has no tenant yet; the caller places it.
     */
    private function paymentForIntentEvent(StripeEvent $event, TenantContext $tenant, string $intentId): ?Payment
    {
        return $tenant->runAsSuperAdmin(function () use ($event, $intentId): ?Payment {
            $byIntent = Payment::query()->where('gateway_ref', $intentId)->first();
            if ($byIntent !== null) {
                return $byIntent;
            }

            $ours = $event->metadataValue('payment_id');
            if ($ours === null) {
                return null;
            }
            $payment = Payment::query()->whereKey($ours)->where('type', 'payment')->where('gateway', 'stripe')->first();
            $account = $event->payload['account'] ?? null;

            return $payment !== null
                && (string) ($payment->gateway_ref ?? '') === ''
                && (string) ($payment->stripe_account_id ?? '') === (is_string($account) ? $account : '')
                ? $payment
                : null;
        });
    }

    /**
     * ⚠️ Release 2 · A6 — a guest's card page COMPLETED: its PaymentIntent is written onto the pending payment that waited for it, and
     * when Stripe says the page is `paid` the payment settles here too (the A4 check on `amount_total`/`currency` applies) — so the
     * folio learns whichever of this and `payment_intent.succeeded` arrives first; the settlement is idempotent under its row lock.
     * Found ONLY by the page's own id (Stripe's, unforgeable). A page opened before A6 (keyed on its intent) is left to that
     * intent's own events. Runs inside the delivery's claim and the organisation's tenant context.
     */
    private function settleFromCompletedPage(StripeEvent $event, FolioService $folios): void
    {
        $sessionId = $event->objectField('id');
        if ($sessionId === null || $event->objectField('mode') !== 'payment') {
            return;
        }

        $payment = Payment::query()->where('type', 'payment')->where('gateway', 'stripe')
            ->where('metadata->checkout_session_id', $sessionId)->first();
        if ($payment === null) {
            return;
        }

        $intent = $event->objectField('payment_intent');
        if ($intent !== null && ! $folios->attachPaymentIntent($payment, $intent)) {
            throw PaymentConfirmationMismatchException::otherIntent((string) $payment->getKey(), $intent);
        }

        if ($event->objectField('payment_status') === 'paid') {
            $folios->settlePayment($payment, 'succeeded', $event->livemode(), $event->objectInt('amount_total'), $event->objectField('currency'));
        }
    }

    private function handleCheckoutSession(StripeEvent $event, TenantContext $tenant): JsonResponse
    {
        $org = CheckoutSessions::organizationFor($event, $tenant);
        if ($org === null) {
            // ⚠️ D-R3-3 / DEC-g (2026-11-11, his "do all"): A TEST-MODE PAGE'S EXPIRY, ARRIVING AFTER ITS ORGANISATION WAS DELETED, IS ROUTINE.
            //    It names the organisation (so it was recorded `failed`, and the daily reconciliation showed one red row) for a page that moved
            //    no money. Recorded `ignored` — with the same reason — only when ALL of: it is an EXPIRY (a page that was paid after the
            //    deletion is an anomaly, `.completed` stays `failed`); Stripe says it is TEST mode (a live event, or one that says nothing,
            //    stays `failed` — money may be involved); it names an organisation; and that organisation is really GONE (one that still
            //    exists, an archived one included, has no record of this page, which is a real problem).
            $named = $event->metadataOrganizationId();
            $routine = $event->type === 'checkout.session.expired'
                && $event->livemode() === false
                && $named !== null
                && ! $tenant->runAsSuperAdmin(fn () => DB::table('organizations')->where('id', $named)->exists());

            return $this->unresolved($event, $tenant, 'a Checkout page this deployment has no record of — never opened here, or its organisation was deleted', routine: $routine);
        }

        try {
            return $tenant->forOrganization($org, fn (): JsonResponse => $this->checkoutSessionOnce($event));
        } catch (PaymentConfirmationMismatchException) {
            return response()->json(['status' => 'unresolved'], 202);   // recorded `failed` with the reason by the claim (A4/A6)
        }
    }

    private function checkoutSessionOnce(StripeEvent $event): JsonResponse
    {
        return $this->once($event, function () use ($event): void {
            CheckoutSessions::closeFromEvent($event);

            // ⚠️ Release 2 · A6 — a guest's card page completed: tie its intent to the payment, and settle it when Stripe says paid
            if ($event->type === 'checkout.session.completed') {
                $this->settleFromCompletedPage($event, app(FolioService::class));
            }

            // ⚠️⚠️ VY-23 (audit of 2026-11-24) — A STOREFRONT PAGE THAT EXPIRED UNPAID GIVES ITS ROOM BACK, NOW. This line is where the audit
            //    pointed: the expiry closed the page's record and nothing else, so the booking it was for stayed confirmed for ever. The
            //    page can no longer be paid, so the booking is released (UnpaidBookingRelease — never a booking with money in, never one a
            //    person changed). Only for a page the storefront opened for a booking: a subscription page carries no reservation.
            if ($event->type === 'checkout.session.expired') {
                app(UnpaidBookingRelease::class)->afterCheckoutExpired($event->objectField('id'), $event->metadataValue('reservation_id'));
            }
        });
    }

    private function handleDispute(StripeEvent $event, TenantContext $tenant): JsonResponse
    {
        $intent = $event->objectField('payment_intent');
        $payment = $intent === null ? null : $tenant->runAsSuperAdmin(
            fn () => Payment::query()->where('gateway_ref', $intent)->where('type', '!=', 'refund')->first(),
        );
        if ($payment === null) {
            return $this->unresolved($event, $tenant, 'a dispute on a payment this deployment has no record of — its organisation may have been deleted; answer it in Stripe');
        }

        $disputeId = $event->objectField('id');
        if ($disputeId === null) {
            return $this->unresolved($event, $tenant, 'a dispute event that names no dispute');
        }
        $status = (string) ($event->objectField('status') ?? 'needs_response');

        // each dispute by Stripe's own id, ordered by the event's own time — see PaymentDispute::record()
        return $tenant->forOrganization((string) $payment->organization_id, fn (): JsonResponse => $this->once(
            $event,
            fn () => PaymentDispute::record($payment, $disputeId, $status, $event->created(), $event->livemode()),
        ));
    }
}
