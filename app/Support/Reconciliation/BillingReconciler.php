<?php

declare(strict_types=1);

namespace App\Support\Reconciliation;

use App\Exceptions\Folio\PaymentConfirmationMismatchException;
use App\Models\Owner;
use App\Models\OwnerLedgerEntry;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\WebhookEvent;
use App\Payments\Stripe\StripeClientInterface;
use App\Services\FolioService;
use App\Support\Billing\BillingEventOrganization;
use App\Support\Billing\PurchasedPlan;
use App\Support\Events\AuditEventRecorder;
use App\Support\Marketing\MarketingPricing;
use App\Support\Tenancy\TenantContext;
use Throwable;

/**
 * ⚠️⚠️ THE ANSWER TO "HOW WOULD ANYONE KNOW?" — asked and left unanswered fourteen passes running.
 *
 * EVERY defect this sequence produced was SILENT. Not one announced itself; each was found because somebody
 * happened to look, and the absence of a check decided three separate design arguments. These checks are
 * not invented — **each is derived from a defect that actually happened here**, and each names the pass
 * that found it. A check nobody can trace to a real defect is speculation.
 *
 * ⚠️⚠️ IT REPORTS; IT REPAIRS ONE THING, AND NEVER SILENTLY. A job that silently corrects drift removes the evidence that drift
 * happened — and every one of these was found BECAUSE A TRACE SURVIVED. Release 2 · A9 (his answer of 2026-12-08: "reconcile
 * hourly, safe repairs only, never move money") allows exactly ONE repair, under `--repair`: a card payment Stripe says is PAID
 * that is still pending here (its webhook never landed) is settled through the same path the webhook uses, for the amount and
 * currency Stripe states (A4 refuses a different one). It records money that already moved; it moves none. Every repair is a
 * REPAIRED line in the run's report and a `payment.reconciled` audit row, so the trace survives the fix. Nothing else here writes
 * to a subscription, an owner, a plan, a payment, a ledger row or a webhook row.
 *
 * ⚠️ TENANT SCOPES DROPPED, SOFT-DELETE KEPT — the precedent {@see BillingEventOrganization}
 * set. A reconciliation spans every tenant and has no request context, so `runAsSuperAdmin` IS the tenant
 * resolution rather than a bypass; but a soft-deleted row must not resurrect into a finding.
 */
class BillingReconciler
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly StripeClientInterface $stripe,
    ) {}

    /**
     * Release 2 · A9 — a card payment's page younger than this is still in flight (its webhook normally lands within seconds);
     * it is neither reported nor repaired yet.
     */
    public const PAID_AT_STRIPE_AFTER_MINUTES = 15;

    /**
     * @param  bool  $repair  Release 2 · A9 — settle a card payment Stripe says is paid but is still pending here (the ONE repair)
     * @return list<CheckResult>
     */
    public function run(bool $repair = false): array
    {
        return $this->tenant->runAsSuperAdmin(fn (): array => [
            $this->unprocessedWebhookEvents(),
            $this->settlementsWithoutAuditRows(),
            $this->refundsWithoutOwnerAdjustment(),
            $this->paymentsConfirmedForADifferentAmount(),
            $this->collidingPlanTiers(),
            $this->cardPaymentsPaidAtStripe($repair),
            $this->subscriptionPlanAgreesWithStripe(),
            $this->subscriptionStatusAgreesWithStripe(),
            $this->ownerPayoutFlagAgreesWithStripe(),
        ]);
    }

    // ══ LOCAL CHECKS — no network, so they keep working when Stripe does not ═══════════════════════

    /**
     * ⚠️ WEBHOOK-EVENT-LOSS + BILLING-EVENT-RESOLUTION. A delivery that failed leaves a `failed` row and is
     * re-claimable; one that could not be placed at all is now written `failed` with its reason instead of
     * vanishing. Either way nobody looks. This is that look.
     *
     * ⚠️ A REPAIR HERE WOULD BE RE-CLAIMING THE ROW — the one arguable case, and it is refused: re-running
     * a webhook is re-running whatever it does, and the claim already admits Stripe's own retry. Deciding
     * for the founder that a stuck delivery should be replayed is exactly the silent correction this exists
     * to prevent.
     */
    private function unprocessedWebhookEvents(): CheckResult
    {
        $rows = WebhookEvent::query()
            ->whereIn('status', [WebhookEvent::STATUS_FAILED, WebhookEvent::STATUS_RECEIVED])
            ->orderByDesc('id')->limit(self::SAMPLE)->get();

        $total = WebhookEvent::query()->count();

        return new CheckResult(
            key: 'webhook_events_unprocessed',
            title: 'Webhook deliveries that never reached `processed`',
            source: 'WEBHOOK-EVENT-LOSS · BILLING-EVENT-RESOLUTION',
            needsStripe: false,
            examined: $total,
            disagreements: $rows->map(fn (WebhookEvent $e): array => [
                'subject' => (string) $e->external_event_id,
                'detail' => $e->event_type.' is `'.$e->status.'`: '.($e->error ?? 'no reason recorded'),
            ])->all(),
        );
    }

    /**
     * ⚠️ POST-COMMIT-TRAIL. The settlement commits inside a transaction and the trail is written after it;
     * a post-commit throw left the money right and the record missing, permanently, because the retry hit
     * the handler's own status guard. The resume added there recovers it on a redelivery — this finds the
     * ones no redelivery ever came for.
     *
     * ⚠️ A REPAIR WOULD BE WRITING THE AUDIT ROW NOW, and it is refused: an audit row asserts who did what
     * and when, and a reconciliation knows none of those. A fabricated actor on an evidence table is worse
     * than an absence that can be investigated.
     */
    private function settlementsWithoutAuditRows(): CheckResult
    {
        $settled = Payment::query()->whereIn('status', ['succeeded', 'failed']);

        $offenders = (clone $settled)
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')->from('audit_events as a')
                    ->whereColumn('a.subject_id', 'payments.id')
                    ->whereIn('a.action', [
                        'payment.settled', 'payment.refund_settled', 'payment.recorded', 'payment.refunded',
                    ]);
            })
            ->orderByDesc('processed_at')->limit(self::SAMPLE)->get();

        return new CheckResult(
            key: 'settlement_without_audit',
            title: 'Settled payments and refunds with no settlement audit row',
            source: 'POST-COMMIT-TRAIL',
            needsStripe: false,
            examined: (clone $settled)->count(),
            disagreements: $offenders->map(fn (Payment $p): array => [
                'subject' => (string) $p->getKey(),
                'detail' => $p->type.' settled `'.$p->status.'` with no audit row',
            ])->all(),
        );
    }

    /**
     * ⚠️ POST-COMMIT-TRAIL — the ACCOUNTING half, and the reason that pass outranked its own brief. A
     * succeeded refund on an owner-attributed reservation posts the owner's debit through a synchronous
     * listener; when a listener ahead of it threw, the guest was refunded and the owner was never debited.
     * The ordering fix stops that shape recurring; this finds any that already happened.
     *
     * ⚠️ A REPAIR WOULD BE POSTING THE LEDGER ROW — refused outright. It is real money on an owner's
     * statement, `attributeRefund` weighs shares across owners, and a reconciliation guessing at that is
     * precisely the silent correction this project has spent months arguing against.
     */
    private function refundsWithoutOwnerAdjustment(): CheckResult
    {
        $refunds = Payment::query()->where('type', 'refund')->where('status', 'succeeded');

        $offenders = (clone $refunds)->orderByDesc('processed_at')->limit(self::SAMPLE)->get()
            ->filter(function (Payment $refund): bool {
                // Only reservations that are actually owner-attributed can owe an adjustment.
                $attributed = OwnerLedgerEntry::query()
                    ->where('reservation_id', $refund->reservation_id)->exists();

                if (! $attributed) {
                    return false;
                }

                return ! OwnerLedgerEntry::query()
                    ->where('idempotency_key', 'like', 'refund:'.$refund->getKey().':%')->exists();
            });

        return new CheckResult(
            key: 'refund_without_owner_adjustment',
            title: 'Succeeded refunds on owner-attributed stays with no owner-ledger adjustment',
            source: 'POST-COMMIT-TRAIL',
            needsStripe: false,
            examined: (clone $refunds)->count(),
            disagreements: $offenders->map(fn (Payment $p): array => [
                'subject' => (string) $p->getKey(),
                'detail' => 'refund settled but no `refund:'.$p->getKey().':*` ledger adjustment exists',
            ])->values()->all(),
        );
    }

    /**
     * ⚠️ RELEASE 2 · A4 (2026-12-08). Stripe said a card payment succeeded, for a different amount or currency than the payment
     * we were waiting for, so it was NOT counted as paid ({@see FolioService::settlePayment()}). The guest paid
     * something; the folio still shows the balance owed; the unpaid-booking sweep leaves the booking alone. Listed here until a
     * person settles it — a refund at Stripe and a new payment, or a payment recorded at the desk.
     *
     * ⚠️ A REPAIR WOULD BE SETTLING IT ANYWAY, or for Stripe's amount — refused, and the hourly `--repair` never touches one: which
     *    figure is right (ours or what was taken) is a decision about real money, not a drift.
     */
    private function paymentsConfirmedForADifferentAmount(): CheckResult
    {
        $card = Payment::query()->where('gateway', 'stripe')->where('type', 'payment');

        $offenders = (clone $card)->where('status', 'pending')->whereNotNull('confirmation_mismatch_at')
            ->orderByDesc('confirmation_mismatch_at')->limit(self::SAMPLE)->get();

        return new CheckResult(
            key: 'payment_confirmation_mismatch',
            title: 'Card payments Stripe confirmed for a different amount or currency (not counted as paid)',
            source: 'RELEASE-2-A4',
            needsStripe: false,
            examined: (clone $card)->count(),
            disagreements: $offenders->map(function (Payment $p): array {
                $seen = data_get($p->metadata, 'confirmation_mismatch', []);

                return [
                    'subject' => (string) $p->getKey(),
                    'detail' => sprintf(
                        'Stripe took %s %s; %s %s was expected — still pending, settle it by hand',
                        data_get($seen, 'stated_minor') ?? '(no amount)',
                        data_get($seen, 'stated_currency') ?? '(no currency)',
                        (string) $p->amount_minor,
                        strtoupper((string) $p->currency),
                    ),
                ];
            })->all(),
        );
    }

    /**
     * ⚠️⚠️ RELEASE 2 · A9 — A CARD PAYMENT STRIPE SAYS IS PAID, STILL PENDING HERE. The guest paid on Stripe's page and the webhook
     * that records it never landed (a delivery lost, the site parked, a deploy at the wrong second): the folio still shows the
     * balance owed. Each pending card payment older than {@see PAID_AT_STRIPE_AFTER_MINUTES} is asked of Stripe, on the account
     * it was charged on.
     *
     * With `--repair` — and only for a page Stripe says is COMPLETE and PAID, in the same mode as the payment — it is settled
     * through {@see FolioService::settleFromCheckoutPage()} (the webhook's own path), for the amount and currency Stripe states:
     * a different amount is refused there (A4) and stays a finding. Everything else is reported, never changed:
     *   · a page Stripe CLOSED unpaid (the expiry event was missed — closing a booking is not a money record);
     *   · a payment Stripe confirmed for a different amount (its own check above; never touched);
     *   · a page Stripe cannot be asked about (unchecked, with the reason).
     */
    private function cardPaymentsPaidAtStripe(bool $repair): CheckResult
    {
        $pending = Payment::query()->where('gateway', 'stripe')->where('type', 'payment')->where('status', 'pending')
            ->whereNull('confirmation_mismatch_at')->whereNotNull('metadata->checkout_session_id')
            ->where('created_at', '<=', now()->subMinutes(self::PAID_AT_STRIPE_AFTER_MINUTES))
            ->orderBy('created_at')->limit(self::SAMPLE)->get();

        $disagreements = [];
        $unchecked = [];
        $repaired = [];

        foreach ($pending as $payment) {
            $subject = (string) $payment->getKey();
            $sessionId = (string) data_get($payment->metadata, 'checkout_session_id');

            try {
                $page = $this->stripe->retrieveCheckoutPage($sessionId, $payment->stripe_account_id);
            } catch (Throwable $e) {
                $unchecked[] = ['subject' => $subject, 'detail' => 'Stripe could not be asked about its page ('.class_basename($e).')'];

                continue;
            }

            if ($page->status === 'open') {
                continue;   // the guest has not paid yet — agrees
            }

            $took = sprintf('%s %s', $page->amountTotal ?? '(no amount)', strtoupper((string) ($page->currency ?? '')));
            if ($page->status === 'expired') {
                $disagreements[] = ['subject' => $subject, 'detail' => 'Stripe closed its page unpaid; still pending here (the expiry event never landed) — not repaired'];

                continue;
            }
            if ($page->status !== 'complete' || $page->paymentStatus !== 'paid') {
                $disagreements[] = ['subject' => $subject, 'detail' => sprintf('Stripe says its page is %s / %s; still pending here', $page->status ?? '(no status)', $page->paymentStatus ?? '(no payment status)')];

                continue;
            }
            if ($payment->livemode !== null && $page->livemode !== null && $payment->livemode !== $page->livemode) {
                $disagreements[] = ['subject' => $subject, 'detail' => 'Stripe says paid, but in the other mode (live vs test) — not repaired'];

                continue;
            }
            if (! $repair) {
                $disagreements[] = ['subject' => $subject, 'detail' => "Stripe says PAID ({$took}); still pending here — `billing:reconcile --repair` settles it"];

                continue;
            }

            try {
                // a repair is counted, and audited, only when the settlement really happened — never because a guard above passed
                $settled = $this->tenant->forOrganization((string) $payment->organization_id, function () use ($payment, $page, $sessionId, $took): bool {
                    if (! app(FolioService::class)->settleFromCheckoutPage($payment, $page->paymentIntentId, $page->paymentStatus, $page->livemode, $page->amountTotal, $page->currency)) {
                        return false;
                    }
                    app(AuditEventRecorder::class)->record('payment.reconciled', $payment->fresh() ?? $payment, ['status' => 'pending'], [
                        'status' => 'succeeded', 'checkout_session_id' => $sessionId, 'stripe_says' => $took, 'by' => 'billing:reconcile --repair',
                    ]);

                    return true;
                });
                if ($settled) {
                    $repaired[] = ['subject' => $subject, 'detail' => "settled — Stripe says its page was paid ({$took}); the webhook never landed"];
                } else {
                    $disagreements[] = ['subject' => $subject, 'detail' => "Stripe says paid ({$took}), but the settlement did not happen — not repaired"];
                }
            } catch (PaymentConfirmationMismatchException) {
                $disagreements[] = ['subject' => $subject, 'detail' => "Stripe says paid ({$took}), not what was expected — held for a person (A4), not settled"];
            }
        }

        return new CheckResult(
            key: 'card_payment_paid_at_stripe',
            title: 'Card payments Stripe says are PAID that are still pending here',
            source: 'RELEASE-2-A9',
            needsStripe: true,
            examined: $pending->count(),
            disagreements: $disagreements,
            unchecked: $unchecked,
            repaired: $repaired,
        );
    }

    /**
     * ⚠️ PLAN-CATALOGUE-RESIDUALS. Two codes deriving one `(tierKey, interval)` made the pricing page render
     * the collider's price under the real tier's name — measured. A validator now refuses that at both
     * admin doors, but a validator cannot reach a seeder, a migration or a direct write, and that limit was
     * stated rather than hidden. This is the half that sees those.
     *
     * ⚠️ A REPAIR WOULD BE RENAMING A PLAN — refused. A plan code is an identity a founder chose.
     */
    private function collidingPlanTiers(): CheckResult
    {
        $plans = Plan::query()->get(['id', 'code', 'interval']);
        $seen = [];
        $clashes = [];

        foreach ($plans as $plan) {
            $key = MarketingPricing::tierKey((string) $plan->code).'|'.$plan->interval;

            if (isset($seen[$key])) {
                $clashes[] = [
                    'subject' => (string) $plan->code,
                    'detail' => 'resolves to the same tier and cycle as `'.$seen[$key].'` — one will not render on /pricing',
                ];

                continue;
            }

            $seen[$key] = (string) $plan->code;
        }

        return new CheckResult(
            key: 'plan_tier_collision',
            title: 'Plans resolving to the same (tier, interval)',
            source: 'PLAN-CATALOGUE-RESIDUALS',
            needsStripe: false,
            examined: $plans->count(),
            disagreements: $clashes,
        );
    }

    // ══ STRIPE CHECKS — three outcomes, and unreachable is UNCHECKED ═══════════════════════════════

    /**
     * ⚠️ BILLING-PURCHASED-PLAN. A purchase never wrote the subscription's plan: an org bought Essential,
     * Stripe billed €49, and `plan_id` still said Pro — so the app billed from Pro's captured terms.
     * Measured end to end. This is the standing version of that measurement.
     *
     * ⚠️ It reuses {@see PurchasedPlan} rather than re-deriving the price→plan map: a second copy is how
     * the two would drift, and the drift would be invisible because both would look right alone.
     *
     * ⚠️ A REPAIR WOULD BE WRITING `plan_id` FROM A RECONCILIATION — never. What a customer is on is
     * decided by what they bought and what the webhook recorded, not by a nightly job's opinion.
     */
    private function subscriptionPlanAgreesWithStripe(): CheckResult
    {
        return $this->overSubscriptions(
            key: 'subscription_plan_vs_stripe',
            title: 'Subscription plan against the Stripe Price actually being billed',
            source: 'BILLING-PURCHASED-PLAN',
            compare: function (Subscription $local, $live): ?string {
                $purchased = PurchasedPlan::fromSubscription($live);

                if ($purchased->problem !== null) {
                    return null;   // an unresolvable price is the purchased-plan pass's own refusal, not drift
                }

                $charged = $purchased->plan;

                if ($charged === null || (string) $charged->getKey() === (string) $local->plan_id) {
                    return null;
                }

                return 'Stripe is billing `'.$charged->code.'` but the subscription records plan ['.$local->plan_id.']';
            },
        );
    }

    /**
     * ⚠️ BILLING-WEBHOOK-ORDERING + BILLING-INVOICE-ORDERING + BILLING-EVENT-RESOLUTION. Out-of-order events
     * once wrote older state over newer; a late `invoice.paid` restored service to a CANCELLED account; and
     * both invoice handlers were inert in production, so a failed payment never marked an org `past_due` and
     * a customer whose card stopped working kept full access indefinitely. Every one of those shows up here
     * as a status this product holds that Stripe does not.
     *
     * ⚠️ A REPAIR WOULD BE FLIPPING `status` — refused. That is the access gate; a job silently restoring or
     * revoking an operator's whole back office is not something this should decide at 03:00.
     */
    private function subscriptionStatusAgreesWithStripe(): CheckResult
    {
        return $this->overSubscriptions(
            key: 'subscription_status_vs_stripe',
            title: 'Subscription status against Stripe',
            source: 'BILLING-WEBHOOK-ORDERING · BILLING-INVOICE-ORDERING · BILLING-EVENT-RESOLUTION',
            compare: function (Subscription $local, $live): ?string {
                $mapped = match ($live->status) {
                    'active', 'trialing' => 'active',
                    'past_due', 'unpaid' => 'past_due',
                    'canceled', 'incomplete_expired' => 'canceled',
                    default => null,
                };

                if ($mapped === null) {
                    return null;   // a status this product deliberately maps to "leave alone"
                }

                return $mapped !== (string) $local->status
                    ? 'Stripe says `'.$live->status.'` (→ '.$mapped.') but this product holds `'.$local->status.'`'
                    : null;
            },
        );
    }

    /**
     * ⚠️ CONNECT-ACCOUNT-ORDERING. A late `account.updated` re-enabled payouts Stripe had disabled — the
     * pass that established the asymmetry between enabling and disabling. A flag this product holds `true`
     * while Stripe holds `false` means the payout rail believes it may send money it may not.
     *
     * ⚠️ A REPAIR WOULD BE FLIPPING THE FLAG — refused for the same reason that pass threw rather than
     * degraded on an unverifiable enable: this one is about real money leaving.
     */
    private function ownerPayoutFlagAgreesWithStripe(): CheckResult
    {
        $owners = Owner::query()
            ->whereNotNull('stripe_connect_account_id')
            ->orderBy('id')->limit(self::SAMPLE)->get();

        $disagreements = [];
        $unchecked = [];

        foreach ($owners as $owner) {
            try {
                $account = $this->stripe->retrieveConnectAccount((string) $owner->stripe_connect_account_id);
            } catch (Throwable $e) {
                // ⚠️ UNCHECKED, NOT CLEAR.
                $unchecked[] = [
                    'subject' => (string) $owner->getKey(),
                    'detail' => 'could not read the Connect account back: '.$e->getMessage(),
                ];

                continue;
            }

            if ($account->payoutsEnabled !== (bool) $owner->stripe_connect_payouts_enabled) {
                $disagreements[] = [
                    'subject' => (string) $owner->getKey(),
                    'detail' => 'Stripe payouts_enabled='.($account->payoutsEnabled ? 'true' : 'false')
                        .' but this product holds '.($owner->stripe_connect_payouts_enabled ? 'true' : 'false'),
                ];
            }
        }

        return new CheckResult(
            key: 'owner_payouts_flag_vs_stripe',
            title: 'Owner payout capability against the Stripe Connect account',
            source: 'CONNECT-ACCOUNT-ORDERING',
            needsStripe: true,
            examined: $owners->count(),
            disagreements: $disagreements,
            unchecked: $unchecked,
        );
    }

    // ══ shared plumbing ═══════════════════════════════════════════════════════════════════════════

    /** How many objects one check reads at most — a bound on both runtime and Stripe rate limits. */
    private const SAMPLE = 200;

    /**
     * Walk the subscriptions that have a Stripe id, reading each back ONCE.
     *
     * ⚠️ THE FAKE FAILS CLOSED and so does this: `retrieveSubscription()` returns null for an object Stripe
     * does not know, and null becomes UNCHECKED — never "agrees". An unregistered object reading as
     * agreement would be the confident-zero shape one layer down.
     */
    private function overSubscriptions(string $key, string $title, string $source, callable $compare): CheckResult
    {
        $subscriptions = Subscription::query()
            ->whereNotNull('stripe_subscription_id')
            ->orderBy('id')->limit(self::SAMPLE)->get();

        $disagreements = [];
        $unchecked = [];

        foreach ($subscriptions as $subscription) {
            try {
                $live = $this->stripe->retrieveSubscription((string) $subscription->stripe_subscription_id);
            } catch (Throwable $e) {
                $unchecked[] = [
                    'subject' => (string) $subscription->getKey(),
                    'detail' => 'Stripe could not be reached: '.$e->getMessage(),
                ];

                continue;
            }

            if ($live === null) {
                $unchecked[] = [
                    'subject' => (string) $subscription->getKey(),
                    'detail' => 'Stripe does not know subscription ['.$subscription->stripe_subscription_id.']',
                ];

                continue;
            }

            $problem = $compare($subscription, $live);

            if (is_string($problem)) {
                $disagreements[] = ['subject' => (string) $subscription->getKey(), 'detail' => $problem];
            }
        }

        return new CheckResult(
            key: $key, title: $title, source: $source, needsStripe: true,
            examined: $subscriptions->count(),
            disagreements: $disagreements,
            unchecked: $unchecked,
        );
    }
}
