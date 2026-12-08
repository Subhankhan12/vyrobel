<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use App\Http\Controllers\StripeConnectWebhookController;
use App\Http\Controllers\StripeWebhookController;
use App\Services\BillingWebhookService;

/**
 * Release 2 · A10 — the event types each of the two Stripe webhook endpoints must be sent, in ONE place: `stripe:setup` subscribes
 * the endpoints to them and `stripe:preflight` checks Stripe still sends them. Each list is exactly what its receiver acts on
 * ({@see StripeWebhookController}, {@see StripeConnectWebhookController}, {@see BillingWebhookService}) — a test posts every type
 * to its receiver and proves none is answered "an event type this deployment does not act on".
 *
 * ⚠️ The two endpoints have separate signing secrets: `/webhooks/stripe` (the platform's own account — subscriptions, its own
 *    payments) and `/webhooks/stripe/connect` (the operators' and owners' connected accounts — card pages, payouts).
 */
final class StripeWebhookEvents
{
    /** `/webhooks/stripe` — the platform account's own events. */
    public const ACCOUNT = [
        'checkout.session.completed',
        'checkout.session.expired',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'invoice.paid',
        'invoice.payment_failed',
        'payment_intent.succeeded',
        'payment_intent.payment_failed',
        'payment_intent.canceled',
        'refund.updated',
        'refund.failed',
        'charge.dispute.created',
        'charge.dispute.updated',
        'charge.dispute.closed',
    ];

    /** `/webhooks/stripe/connect` — events of connected accounts (an endpoint created with `connect: true`). */
    public const CONNECT = [
        'account.updated',
        'transfer.created',
        'transfer.updated',
        'checkout.session.completed',
        'checkout.session.expired',
        'payment_intent.succeeded',
        'payment_intent.payment_failed',
        'payment_intent.canceled',
        'refund.updated',
        'refund.failed',
        'charge.dispute.created',
        'charge.dispute.updated',
        'charge.dispute.closed',
    ];

    /**
     * The two endpoints: their address on this site, the events each needs, and whether it listens to connected accounts.
     *
     * @return array{account: array{url: string, events: list<string>, connect: bool}, connect: array{url: string, events: list<string>, connect: bool}}
     */
    public static function endpoints(): array
    {
        return [
            'account' => ['url' => route('webhooks.stripe'), 'events' => self::ACCOUNT, 'connect' => false],
            'connect' => ['url' => route('webhooks.stripe.connect'), 'events' => self::CONNECT, 'connect' => true],
        ];
    }
}
