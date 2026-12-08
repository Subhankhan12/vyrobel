<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Organization;
use App\Support\Billing\SubscriptionStatus;
use App\Support\I18n\LocalDate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Release 2 · A7 (2026-12-08) — "your subscription payment failed", to the people in the organisation who can renew it (who hold
 * `billing.manage`), on days 0, 3 and 6 of the {@see SubscriptionStatus::GRACE_DAYS}-day grace. It names the date the workspace
 * becomes read-only and where to pay the open invoice; it never states an amount (the invoice is Stripe's) and carries no card detail.
 * Sent by `billing:payment-failed-reminders` through the ordinary mailer — ⚠️ production's mail is OFF today (OPEN F13/F15), so
 * there it is only logged.
 */
class SubscriptionPaymentFailedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Organization $organization,
        public readonly Carbon $readOnlyFrom,
        public readonly int $day,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->day === 0
            ? __('php/mail/subscription_payment_failed_mail.subject_first', ['organization' => (string) $this->organization->name])
            : __('php/mail/subscription_payment_failed_mail.subject_reminder', ['organization' => (string) $this->organization->name]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.subscription-payment-failed', with: [
            'organizationName' => (string) $this->organization->name,
            'readOnlyFrom' => $this->readOnlyFrom->translatedFormat(LocalDate::pattern('j M Y')),
            'billingUrl' => route('app.billing'),
        ]);
    }
}
