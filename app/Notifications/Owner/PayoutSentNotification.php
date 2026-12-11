<?php

declare(strict_types=1);

namespace App\Notifications\Owner;

use App\Models\Payout;
use App\Notifications\FeedNotification;
use App\Payouts\Rails\ManualPayoutRail;
use App\Support\Money\MoneyFormatter;

/**
 * Owner: a payout was sent to them — or, on the manual rail, recorded as paid by their management team (VY-20) — dispatched
 * on the REAL `payout.paid` domain event to the ONE
 * owner the payout belongs to. Finance category; links to the owner's Payouts page. Integer money via
 * {@see MoneyFormatter} (the same figure as the payout/statement).
 */
class PayoutSentNotification extends FeedNotification
{
    public function __construct(private Payout $payout) {}

    public function eventKey(): string
    {
        return 'payout_sent';
    }

    public function category(): string
    {
        return 'finance';
    }

    public function data(object $notifiable): array
    {
        $amount = MoneyFormatter::display((int) $this->payout->amount_minor, (string) $this->payout->currency);

        // ⚠️ VY-20 — A MANUAL PAYOUT IS A RECORD, NOT A TRANSFER. On the manual rail ({@see ManualPayoutRail}) the management
        //    team pays from its own bank and marks the payout paid here; Vyrobel moves no money and knows nothing of the
        //    transfer. "Payout sent · on its way to your account" told the owner Vyrobel had sent it. It now says who recorded
        //    what. The Stripe rail's words stay: there Vyrobel really did send the transfer.
        $key = $this->payout->rail === 'manual' ? '_manual' : '';

        return [
            'title' => $this->t('title', 'php/notifications/owner/payout_sent_notification.title'.$key),
            'context' => $this->t('context', 'php/notifications/owner/payout_sent_notification.context'.$key, ['amount' => $amount]),
            'url' => route('owner.payouts', [], false),
            'category' => 'finance',
        ];
    }
}
