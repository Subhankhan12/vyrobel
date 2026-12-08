<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Guest\Concerns\ResolvesGuest;
use App\Models\Folio;
use App\Models\Organization;
use App\Services\FolioService;
use App\Services\OperatorConnectService;
use App\Support\Folio\FolioTotals;
use App\Support\Money\Money;
use App\Support\Payments\FolioCardPage;
use App\Support\Payments\FolioCardPageResult;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Guest folio card charge (Phase 8 · SG2 — LIVE Stripe, test-mode-first). The guest pays their OWN booking's
 * balance via a hosted Stripe Checkout — the card NEVER touches our server (PCI SAQ A). 🔒 The folio records
 * the money ONLY on the `payment_intent.succeeded` WEBHOOK: here we pre-create a PENDING Payment against the
 * session's PaymentIntent and redirect; the existing webhook settles it ({@see FolioService}).
 *
 * 🔒 GUEST ISOLATION (#28): the booking is resolved THROUGH the authenticated guest's own reservations
 * ({@see ResolvesGuest}), never a request id — a foreign booking id simply doesn't resolve (404). A double-click
 * can't double-charge — {@see FolioCardPage} (Release 2 · A5) sends a second press for the same balance to the SAME open page,
 * under a lock on the folio, and never lets a folio have two payable pages.
 */
class GuestFolioPaymentController extends Controller
{
    use ResolvesGuest;

    public function pay(Request $request, string $reservation): RedirectResponse
    {
        // 🔒 The guest's OWN booking only — resolved through their reservations relation.
        $booking = $this->guest()->reservations()->whereKey($reservation)->firstOrFail();

        $folio = Folio::query()->where('reservation_id', $booking->getKey())->first();
        $totals = $folio !== null ? FolioTotals::for($folio) : ['balance_minor' => 0];
        $balanceMinor = (int) $totals['balance_minor'];

        if ($folio === null || $balanceMinor <= 0) {
            return redirect()->to(route('guest.payments'))->with('pay_notice', __('php/http/controllers/guest/guest_folio_payment_controller.nothing_due'));
        }

        $amount = Money::of($balanceMinor, (string) $booking->currency);
        $orgId = (string) $booking->organization_id;

        try {
            // ⚠️⚠️ DIRECT CHARGE. The account is resolved (and its readiness re-read from Stripe) BEFORE
            //    the session is created — there is no platform fallback, so an unverified operator simply
            //    cannot take a card.
            $connectedAccountId = app(TenantContext::class)->forOrganization(
                $orgId,
                fn (): string => app(OperatorConnectService::class)->accountForCharge(
                    Organization::query()->findOrFail($orgId),
                ),
            );

            // ⚠️⚠️ Release 2 · A5 + A6 — ONE way a folio's card page opens (FolioCardPage): the pending payment comes first and
            //    Stripe finds it by its id (real Stripe names no PaymentIntent when a page is created, so this used to refuse every
            //    payment as "couldn't start"); a second press for the same balance reuses the open page; never two payable pages.
            $page = app(TenantContext::class)->forOrganization($orgId, fn (): FolioCardPageResult => app(FolioCardPage::class)->open(
                folio: $folio,
                amount: $amount,
                description: 'Booking '.$booking->reference,
                successUrl: route('guest.payments').'?paid=1',
                cancelUrl: route('guest.payments').'?canceled=1',
                connectedAccountId: $connectedAccountId,
                stripeMetadata: ['organization_id' => $orgId, 'reservation_id' => (string) $booking->getKey(), 'folio_id' => (string) $folio->getKey()],
                paymentMetadata: ['reservation_id' => (string) $booking->getKey(), 'source' => 'guest_checkout'],
            ));
        } catch (Throwable $e) {
            report($e);

            return redirect()->to(route('guest.payments'))->with('pay_error', __('php/http/controllers/guest/guest_folio_payment_controller.start_failed'));
        }

        if ($page->isProcessing()) {
            return redirect()->to(route('guest.payments'))->with('pay_notice', __('php/http/controllers/guest/guest_folio_payment_controller.processing'));
        }

        // UX only — the folio is settled on the webhook. Off-site to Stripe's hosted, PCI-scoped card page.
        return redirect()->away((string) $page->url);
    }
}
