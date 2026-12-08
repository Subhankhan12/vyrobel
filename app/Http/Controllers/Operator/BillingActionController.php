<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operator;

use App\Exceptions\Billing\SubscriptionPastDueException;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Payments\Stripe\StripeClientInterface;
use App\Services\BillingService;
use App\Services\BillingWebhookService;
use App\Services\SubscriptionLifecycleService;
use App\Support\Billing\StripeTaxIdSync;
use App\Support\Billing\SubscriptionStatus;
use App\Support\I18n\LocalDate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Billing writes (Phase 7b · SG2) — company/VAT capture + the account-gated subscribe seam. Locked
 * operator-mutation pattern (POST → controller → PRG); tenant-scoped (the org from the active context);
 * route-gated `can:billing.manage` (the founder / Property Owner, NOT Front Desk).
 */
class BillingActionController extends Controller
{
    /** Save the org's billing identity (company legal name + VAT id) — the operator's own business data, no card. */
    public function saveCompany(Request $request): RedirectResponse
    {
        $org = Organization::query()->findOrFail(app(TenantContext::class)->id());

        $data = $request->validate([
            'billing_company' => ['nullable', 'string', 'max:255'],
            'billing_vat_id' => ['nullable', 'string', 'max:64'],
            'billing_email' => ['nullable', 'email', 'max:255'],
        ]);

        $org->update([
            'billing_company' => $data['billing_company'] ?? null,
            'billing_vat_id' => $data['billing_vat_id'] ?? null,
            'billing_email' => $data['billing_email'] ?? $org->billing_email,
        ]);

        // DO-BILL-1 — a corrected or newly-entered VAT number must reach Stripe, or the org keeps being taxed
        // on a number it has already given us. No-ops when there is no Stripe customer yet.
        StripeTaxIdSync::push($org->fresh() ?? $org);

        return redirect()->back()->with('billing_notice', __('php/http/controllers/operator/billing_action_controller.details_saved'));
    }

    /**
     * The SUBSCRIBE action (Phase 8 · SG1 — LIVE Stripe Billing, test-mode-first). Creates a Stripe Checkout
     * Session for the chosen tier×interval and redirects the operator to Stripe's hosted card page — the card
     * NEVER touches our server (PCI SAQ A). 🔒 This does NOT activate the org: fulfilment is on the
     * `checkout.session.completed` WEBHOOK ({@see BillingWebhookService}), so a closed tab still
     * activates once Stripe delivers the event. The redirect is UX only.
     */
    public function subscribe(Request $request, BillingService $billing): RedirectResponse
    {
        $org = Organization::query()->findOrFail(app(TenantContext::class)->id());

        $data = $request->validate([
            'plan' => ['required', 'string', 'max:32'],
            'interval' => ['required', 'in:monthly,yearly'],
            'billing_company' => ['nullable', 'string', 'max:255'],
            'billing_vat_id' => ['nullable', 'string', 'max:64'],
        ]);

        // Capture the company/VAT for real invoicing, and set the invoice email for the Stripe customer.
        $org->update([
            'billing_company' => $data['billing_company'] ?? $org->billing_company,
            'billing_vat_id' => $data['billing_vat_id'] ?? $org->billing_vat_id,
        ]);

        // DO-BILL-1 — if this org already has a Stripe customer (a re-subscribe or a plan change), push the
        // number now. On a FIRST subscription there is no customer yet, and Stripe's own `tax_id_collection`
        // (pass 2b) covers that session; the webhook then attaches it for every renewal after.
        StripeTaxIdSync::push($org->fresh() ?? $org);

        try {
            $session = $billing->startCheckout($org, (string) $data['plan'], (string) $data['interval']);
        } catch (SubscriptionPastDueException) {
            // Release 2 · A7 — a second subscription beside a past-due one would be paid twice: pay the open invoice instead.
            return redirect()->to(route('app.billing'))->with('billing_error',
                __('php/http/controllers/operator/billing_action_controller.past_due_pay_invoice'));
        } catch (Throwable $e) {
            report($e);

            return redirect()->to(route('app.billing'))->with('billing_error',
                __('php/http/controllers/operator/billing_action_controller.checkout_failed'));
        }

        // UX only — fulfilment is on the webhook. Off-site to Stripe's hosted, PCI-scoped card page.
        return redirect()->away($session->url);
    }

    /**
     * Release 2 · A7 — PAY THE OPEN INVOICE of a past-due subscription: off to Stripe's own invoice page (pay with the same or a
     * new card — the card never touches our server). The address is asked of Stripe now, never stored. Nothing here marks the
     * workspace paid: `invoice.paid` does, on the webhook, as for every renewal.
     */
    public function payInvoice(StripeClientInterface $stripe): RedirectResponse
    {
        $org = Organization::query()->findOrFail(app(TenantContext::class)->id());
        $subscription = $org->currentSubscription();
        $subscriptionId = $subscription?->stripe_subscription_id;

        if ($subscription === null || ! (new SubscriptionStatus($subscription))->pastDue() || ! is_string($subscriptionId) || $subscriptionId === '') {
            return redirect()->to(route('app.billing'))->with('billing_notice',
                __('php/http/controllers/operator/billing_action_controller.no_invoice_to_pay'));
        }

        try {
            $url = $stripe->openInvoiceUrl($subscriptionId);
        } catch (Throwable $e) {
            report($e);

            return redirect()->to(route('app.billing'))->with('billing_error',
                __('php/http/controllers/operator/billing_action_controller.invoice_page_failed'));
        }

        if ($url === null) {
            // Stripe has no open invoice: it was just paid (the webhook is on its way) or voided. Say so; never guess.
            return redirect()->to(route('app.billing'))->with('billing_notice',
                __('php/http/controllers/operator/billing_action_controller.no_invoice_to_pay'));
        }

        return redirect()->away($url);
    }

    /**
     * PAUSE the workspace (the wireframe's "Pause instead") — read-only for 1–3 months via the REAL
     * {@see SubscriptionLifecycleService}. Genuinely gates the workspace (the shared read-only gate the
     * Dashboard/Calendar/certified-write consume). No charge; audited.
     */
    public function pause(Request $request, SubscriptionLifecycleService $lifecycle): RedirectResponse
    {
        $org = Organization::query()->findOrFail(app(TenantContext::class)->id());
        $months = max(1, min(3, (int) $request->input('months', 1)));

        $until = $lifecycle->pause($org, $months);

        return redirect()->to(route('app.billing'))->with('billing_notice', __('php/http/controllers/operator/billing_action_controller.paused_until', ['date' => $until->translatedFormat(LocalDate::pattern('j M Y'))]));
    }

    /** CANCEL — full access until the paid-through date, then read-only (data kept). REAL; audited. */
    public function cancel(Request $request, SubscriptionLifecycleService $lifecycle): RedirectResponse
    {
        $org = Organization::query()->findOrFail(app(TenantContext::class)->id());

        $from = $lifecycle->cancel($org);

        return redirect()->to(route('app.billing'))->with('billing_notice', __('php/http/controllers/operator/billing_action_controller.cancel_scheduled', ['date' => $from->translatedFormat(LocalDate::pattern('j M Y'))]));
    }

    /** RESUME — clear the pause / scheduled cancellation → the workspace is live again. */
    public function resume(Request $request, SubscriptionLifecycleService $lifecycle): RedirectResponse
    {
        $org = Organization::query()->findOrFail(app(TenantContext::class)->id());

        $lifecycle->resume($org);

        return redirect()->to(route('app.billing'))->with('billing_notice', __('php/http/controllers/operator/billing_action_controller.resumed'));
    }

    /**
     * ⚠️ DEV/TEST ONLY — expire the current trial to demo the access gate (an expired org → the Paywall).
     * NOT a payment or a real state change a user could reach in production: it 404s outside local/testing.
     */
    public function devExpireTrial(Request $request): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        $org = Organization::query()->findOrFail(app(TenantContext::class)->id());
        $subscription = $org->currentSubscription();
        $subscription?->update(['status' => 'trialing', 'trial_ends_at' => now()->subDay()]);

        return redirect()->to(route('app.billing'))->with('billing_notice', __('php/http/controllers/operator/billing_action_controller.dev_trial_expired'));
    }
}
