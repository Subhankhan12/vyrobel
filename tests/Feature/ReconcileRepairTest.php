<?php

declare(strict_types=1);

use App\Models\AuditEvent;
use App\Models\Folio;
use App\Models\Payment;
use App\Models\ReconciliationRun;
use App\Payments\Stripe\FakeStripeClient;
use App\Payments\Stripe\StripeClientInterface;
use App\Services\FolioService;
use App\Support\Folio\FolioTotals;
use App\Support\Money\Money;
use App\Support\Payments\FolioCardPage;
use App\Support\Reconciliation\BillingReconciler;
use App\Support\Reconciliation\CheckResult;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;

// ⚠️⚠️ RELEASE 2 · A9 — THE HOURLY RECONCILIATION AND ITS ONE SAFE REPAIR (his answer of 2026-12-08: "reconcile hourly, safe
// repairs only, never move money").
//
// A card payment Stripe says is PAID, still pending here (its webhook never landed), is settled by `billing:reconcile --repair`
// through the webhook's own path, for the amount Stripe states — it records money that moved and moves none. The repair leaves
// its trace (a REPAIRED line, the run's count, a `payment.reconciled` audit row). Everything else stays a finding: a page Stripe
// closed unpaid, a different amount (A4), a payment already held for a person, a page Stripe cannot be asked about. Without
// `--repair` nothing is written at all.

uses(DatabaseTransactions::class);

/** A booking owing 330.00 with an open Stripe card page (its pending payment), on an organisation that can take cards. */
function rpWorld(): array
{
    test()->travelTo('2026-09-01 10:00:00');
    $s = seedScenario(1);
    $s['account'] = onboardOrgForCards($s);
    /** @var FakeStripeClient $fake */
    $fake = app(StripeClientInterface::class);
    $fake->paymentIntentAtCreation = false;   // like real Stripe
    $s['fake'] = $fake;

    $s['res'] = book($s, ['unit_id' => $s['units'][0]->id]);
    $folios = app(FolioService::class);
    $folio = $folios->openFolio($s['res']);
    $folios->postCharge($folio, 'room', 'Room stay', Money::of(33000, 'EUR'));

    $page = app(TenantContext::class)->forOrganization((string) $s['org']->id, fn () => app(FolioCardPage::class)->open(
        folio: $folio->fresh(), amount: Money::of(33000, 'EUR'), description: 'Booking', successUrl: 'https://example.test/ok',
        cancelUrl: 'https://example.test/no', connectedAccountId: $s['account'],
        stripeMetadata: ['organization_id' => (string) $s['org']->id], paymentMetadata: ['source' => 'desk_link'],
    ));
    $s['payment'] = $page->payment;
    $s['session'] = (string) data_get($page->payment?->metadata, 'checkout_session_id');

    return $s;
}

/** The guest pays on Stripe's page — and the webhook never arrives. */
function rpPaidAtStripe(array $s): void
{
    $s['fake']->completeCheckout($s['session']);
    $s['fake']->checkoutSessions[$s['session']]['payment_intent'] = 'pi_rp_'.substr($s['session'], -10);
}

function rpCheck(bool $repair = false): CheckResult
{
    return collect(app(BillingReconciler::class)->run($repair))->firstWhere('key', 'card_payment_paid_at_stripe');
}

function rpPayment(array $s): Payment
{
    return app(TenantContext::class)->runAsSuperAdmin(fn (): Payment => Payment::query()->findOrFail($s['payment']->getKey()));
}

function rpBalance(array $s): int
{
    return (int) FolioTotals::for(app(TenantContext::class)->runAsSuperAdmin(fn () => Folio::query()->where('reservation_id', $s['res']->id)->firstOrFail()))['balance_minor'];
}

function rpReconciledAudits(array $s): int
{
    return app(TenantContext::class)->runAsSuperAdmin(fn (): int => AuditEvent::query()
        ->where('action', 'payment.reconciled')->where('subject_id', (string) $s['payment']->getKey())->count());
}

// ── 1. The repair ─────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('⚠️⚠️ Stripe says PAID, still pending here: REPORTED without --repair (nothing written), SETTLED with it — and the trace is kept', function () {
    $s = rpWorld();
    rpPaidAtStripe($s);
    test()->travel(16)->minutes();

    $report = rpCheck();
    expect($report->disagreements)->toHaveCount(1)
        ->and($report->disagreements[0]['subject'])->toBe((string) $s['payment']->id)
        ->and($report->repaired)->toBe([])
        ->and(rpPayment($s)->status)->toBe('pending')
        ->and(rpBalance($s))->toBe(33000);

    test()->artisan('billing:reconcile --repair')->assertSuccessful();

    $after = rpPayment($s);
    expect($after->status)->toBe('succeeded')
        ->and($after->gateway_ref)->toBe('pi_rp_'.substr($s['session'], -10))
        ->and(rpBalance($s))->toBe(0)
        ->and(rpReconciledAudits($s))->toBe(1);

    $run = app(TenantContext::class)->runAsSuperAdmin(fn () => ReconciliationRun::query()->latest('started_at')->first());
    $check = collect($run->report)->firstWhere('key', 'card_payment_paid_at_stripe');
    expect($run->repaired)->toBe(1)
        ->and($check['repaired'])->toBe(1)
        ->and($check['repairs'][0]['subject'])->toBe((string) $s['payment']->id);

    // a second hour finds nothing left to repair, and changes nothing
    test()->artisan('billing:reconcile --repair')->assertSuccessful();
    expect(rpReconciledAudits($s))->toBe(1);
});

it('without --repair the command writes nothing to the payment, however long it runs', function () {
    $s = rpWorld();
    rpPaidAtStripe($s);
    test()->travel(16)->minutes();

    test()->artisan('billing:reconcile')->assertFailed();   // drift found → non-zero, so the scheduler notices
    expect(rpPayment($s)->status)->toBe('pending')
        ->and(rpReconciledAudits($s))->toBe(0);
});

// ── 2. What it never repairs ──────────────────────────────────────────────────────────────────────────────────────────────────

it('a page the guest has not paid yet agrees — not reported, not touched', function () {
    $s = rpWorld();
    test()->travel(16)->minutes();

    $check = rpCheck(repair: true);
    expect($check->examined)->toBeGreaterThanOrEqual(1)
        ->and(collect($check->disagreements)->pluck('subject'))->not->toContain((string) $s['payment']->id)
        ->and(rpPayment($s)->status)->toBe('pending');
});

it('⚠️ a page Stripe CLOSED unpaid is reported and NOT repaired, even with --repair', function () {
    $s = rpWorld();
    $s['fake']->expireCheckoutSession($s['session'], $s['account']);
    test()->travel(16)->minutes();

    $check = rpCheck(repair: true);
    expect(collect($check->disagreements)->pluck('subject'))->toContain((string) $s['payment']->id)
        ->and($check->repaired)->toBe([])
        ->and(rpPayment($s)->status)->toBe('pending');
});

it('⚠️⚠️ Stripe says paid for a DIFFERENT amount: --repair refuses (A4) — held for a person, never counted', function () {
    $s = rpWorld();
    rpPaidAtStripe($s);
    $s['fake']->checkoutSessions[$s['session']]['amount_total'] = 1000;
    test()->travel(16)->minutes();

    $check = rpCheck(repair: true);
    $after = rpPayment($s);
    expect($check->repaired)->toBe([])
        ->and(collect($check->disagreements)->pluck('subject'))->toContain((string) $s['payment']->id)
        ->and($after->status)->toBe('pending')
        ->and($after->confirmation_mismatch_at)->not->toBeNull()
        ->and(rpBalance($s))->toBe(33000);

    // and from then on it is the A4 check's, never this one's
    expect(collect(rpCheck(repair: true)->disagreements)->pluck('subject'))->not->toContain((string) $s['payment']->id);
});

it('a page Stripe says is complete but NOT paid (a slow payment method) is reported, not settled', function () {
    $s = rpWorld();
    rpPaidAtStripe($s);
    $s['fake']->checkoutSessions[$s['session']]['payment_status'] = 'unpaid';
    test()->travel(16)->minutes();

    $check = rpCheck(repair: true);
    $mine = collect($check->disagreements)->firstWhere('subject', (string) $s['payment']->id);
    expect($check->repaired)->toBe([])
        ->and($mine)->not->toBeNull()
        ->and($mine['detail'])->toContain('complete / unpaid')   // its own reason, not the fail-safe's
        ->and(rpPayment($s)->status)->toBe('pending')
        ->and(rpReconciledAudits($s))->toBe(0);
});

it('⚠️ a page paid in the OTHER Stripe mode (live vs test) is reported, not settled', function () {
    $s = rpWorld();
    app(TenantContext::class)->runAsSuperAdmin(fn () => Payment::query()->whereKey($s['payment']->getKey())->update(['livemode' => false]));
    rpPaidAtStripe($s);
    $s['fake']->livemode = true;
    test()->travel(16)->minutes();

    $check = rpCheck(repair: true);
    $mine = collect($check->disagreements)->firstWhere('subject', (string) $s['payment']->id);
    $after = rpPayment($s);
    expect($check->repaired)->toBe([])
        ->and($mine['detail'] ?? null)->toContain('other mode')
        ->and($after->status)->toBe('pending')
        ->and($after->livemode)->toBeFalse()
        ->and($after->confirmation_mismatch_at)->toBeNull()
        ->and(rpReconciledAudits($s))->toBe(0);
});

it('a page younger than 15 minutes is still in flight — not examined', function () {
    $s = rpWorld();
    rpPaidAtStripe($s);
    test()->travel(10)->minutes();

    rpCheck(repair: true);
    expect(rpPayment($s)->status)->toBe('pending');
});

it('a page Stripe cannot be asked about is UNCHECKED, never agreeing, never repaired', function () {
    $s = rpWorld();
    unset($s['fake']->checkoutSessions[$s['session']]);   // Stripe: "No such checkout.session"
    test()->travel(16)->minutes();

    $check = rpCheck(repair: true);
    expect(collect($check->unchecked)->pluck('subject'))->toContain((string) $s['payment']->id)
        ->and(rpPayment($s)->status)->toBe('pending');
});

// ── 3. Hourly ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('runs every hour, with the repair, never two at once', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => str_contains((string) $e->command, 'billing:reconcile'));

    expect($event)->not->toBeNull()
        ->and((string) $event->command)->toContain('billing:reconcile --repair')
        ->and($event->expression)->toBe('0 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
