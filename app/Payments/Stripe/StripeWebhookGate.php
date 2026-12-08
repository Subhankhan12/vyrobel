<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Release 2 · A3 (2026-12-08) — the check every verified Stripe event passes BEFORE any handler sees it. A valid signature
 * proves the event came through our endpoint's secret; it does not prove the event belongs here. Refused:
 *  - an event whose `livemode` is not the mode this deployment runs (STRIPE_MODE): a webhook endpoint or its secret is wired
 *    to the other mode, and a test-mode "payment succeeded" must never settle a live booking — or the other way round;
 *  - on the ACCOUNT endpoint (/webhooks/stripe), an event about a CONNECTED account: Connect events belong to the Connect
 *    endpoint, which has its own secret;
 *  - on the CONNECT endpoint (/webhooks/stripe/connect), an event about a connected account this deployment does not know (no
 *    owner's and no operator's `stripe_connect_account_id`, archived ones included).
 *
 * ⚠️ AN EVENT THAT STATES NO MODE, OR (CONNECT) NO ACCOUNT, IS NOT REFUSED. Real Stripe states both on every event, so every
 *    real mismatch is caught; the suite's hand-built events state neither, and refusing them would test the fixtures, not the
 *    rule (OPEN D-STRIPE-UNSTATED-FIELDS). A refusal is recorded `failed` with its reason — a wiring problem is a real one —
 *    and answered 202: a 5xx would make Stripe retry it for days.
 */
final class StripeWebhookGate
{
    /** Why this event must not be acted on at this endpoint — null when it may. */
    public static function refusal(StripeEvent $event, bool $connectEndpoint, TenantContext $tenant): ?string
    {
        $mode = StripeMode::configured();
        if ($mode === null) {
            return 'STRIPE_MODE is neither "test" nor "live", so no Stripe event is acted on';
        }

        $live = $event->livemode();
        if ($live !== null && $live !== ($mode === StripeMode::LIVE)) {
            return sprintf(
                'a %s-mode event reached a deployment in %s mode — a webhook endpoint or its secret is wired to the other mode',
                $live ? 'live' : 'test',
                $mode,
            );
        }

        $account = $event->payload['account'] ?? null;
        $account = is_string($account) && $account !== '' ? $account : null;

        if (! $connectEndpoint) {
            return $account === null
                ? null
                : 'an event about a connected account reached the account endpoint — Connect events belong to /webhooks/stripe/connect';
        }

        if ($account === null) {
            return null;   // not stated — see the class note
        }

        $known = $tenant->runAsSuperAdmin(fn (): bool => DB::table('owners')->where('stripe_connect_account_id', $account)->exists()
            || DB::table('organizations')->where('stripe_connect_account_id', $account)->exists());

        return $known ? null : 'an event about a connected account this deployment does not know';
    }
}
