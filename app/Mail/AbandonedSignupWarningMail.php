<?php

declare(strict_types=1);

namespace App\Mail;

use App\Services\Platform\AbandonedSignupPurge;
use App\Support\I18n\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 2026-12-12 — DEC-5 "C": "Your Vyrobel workspace will be deleted on <date>" — the ONE warning an abandoned signup gets before the
 * automatic clean-up ({@see AbandonedSignupPurge}). Sent to each of the workspace's own people, in their
 * language (Mail::to($user) reads the user's locale preference). Account-level: the default Vyrobel brand, no property.
 */
class AbandonedSignupWarningMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $workspace,
        public readonly CarbonImmutable $deleteOn,
        public readonly string $name,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('php/mail/abandoned_signup_warning_mail.subject', ['date' => $this->date()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.abandoned-signup-warning', with: [
            'workspace' => $this->workspace,
            'name' => $this->name,
            'deleteDate' => $this->date(),   // ⚠️ not 'deleteOn': the public property of that name is handed to the view too and would shadow it
            'signInUrl' => route('login'),
        ]);
    }

    private function date(): string
    {
        return $this->deleteOn->translatedFormat(LocalDate::pattern('j M Y'));
    }
}
