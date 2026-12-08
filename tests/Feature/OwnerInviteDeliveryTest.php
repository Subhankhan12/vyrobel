<?php

declare(strict_types=1);

use App\Mail\OwnerInviteMail;
use App\Models\Organization;
use App\Models\OwnerInvite;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

uses(DatabaseTransactions::class);

// 2026-12-08 — his list (briefs/LIST-2026-12-08.md): "clicking Send invite … saves the invitation but fails to send an email …
// Ensure that recipients receive a professionally designed, role-specific invitation email … Update the invitation status and
// confirmation message to accurately reflect the email delivery status."
// ⚠️ WHY NOTHING IS DELIVERED ON PRODUCTION IS NOT CODE: its mailer is `log` and vyrobel.com has no MX/SPF/DKIM/DMARC (F15, then
//    VY-10's `ops/secrets.sh mail` — his steps). What code owes him: each invite RECORDS what happened to its email (sent / not
//    sent / failed), the page and the confirmation say exactly that, each role gets its own subject, and a mail-server failure is
//    no longer reported as "That email can't be invited — it may already have a Vyrobel account" over an invite already saved.

/** Email "on", with a mail server that refuses every message (the `postmark` driver replaced by one that throws). */
function oidFailingMailServer(): void
{
    config(['mail.default' => 'postmark', 'mail.mailers.postmark' => ['transport' => 'postmark']]);
    // the REAL mail manager (a Mail::fake() earlier in the test replaced the facade's), its postmark mailer rebuilt with this transport
    $root = Mail::getFacadeRoot();
    $manager = $root instanceof MailFake ? $root->manager : $root;
    Mail::swap($manager);
    $manager->purge('postmark');
    $manager->extend('postmark', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Connection refused (the test mail server)');
        }

        public function __toString(): string
        {
            return 'vy-failing://';
        }
    });
}

function oidInvite(array $s, string $email, string $role = 'owner'): TestResponse
{
    return test()->actingAs(operatorUser($s, [], 'Property Owner'))->post(route('app.owners.invite'), array_filter([
        'current_password' => 'password', 'name' => 'Marisol Vega', 'email' => $email, 'role' => $role,
        'commission_pct' => $role === 'owner' ? '18' : null,
    ]));
}

it('⚠️⚠️ records "not sent" while email is off — the invite says "Not emailed", never "Sent"', function () {
    Mail::fake();
    $s = seedScenario(1);

    oidInvite($s, 'off@probe-inbox.net')->assertSessionHas('owners_notice', 'Invite saved for off@probe-inbox.net. Email isn’t being sent from Vyrobel yet, so they haven’t been told.');
    $invite = OwnerInvite::query()->where('email', 'off@probe-inbox.net')->sole();
    expect($invite->mail_status)->toBe(OwnerInvite::MAIL_NOT_SENT)->and($invite->mail_status_at)->not->toBeNull();

    $page = (string) $this->actingAs(operatorUser($s, [], 'Property Owner'))->get(route('app.owners'))->assertOk()->getContent();
    expect($page)->toContain('Not emailed — email is off')->toContain('Invited ')->not->toMatch('~>Sent \d~')->not->toContain('Emailed ');
});

it('⚠️⚠️ records "sent" only when a real mail server took it — with each role’s own subject naming the organisation', function (string $role, string $subject) {
    emailIsBeingSent();
    $s = seedScenario(1);
    $org = (string) Organization::query()->whereKey($s['org']->id)->value('name');

    oidInvite($s, $role.'@probe-inbox.net', $role)->assertSessionHas('owners_notice', 'Invite sent to '.$role.'@probe-inbox.net.')
        ->assertSessionHas('owner_invite_sent', fn (array $sent): bool => $sent['mail'] === 'sent' && $sent['role'] === $role);
    expect(OwnerInvite::query()->where('email', $role.'@probe-inbox.net')->sole()->mail_status)->toBe(OwnerInvite::MAIL_SENT);
    Mail::assertSent(OwnerInviteMail::class, fn (OwnerInviteMail $m): bool => $m->envelope()->subject === str_replace(':org', $org, $subject));

    $page = (string) $this->actingAs(operatorUser($s, [], 'Property Owner'))->get(route('app.owners'))->assertOk()->getContent();
    expect($page)->toContain('Emailed ')->not->toContain('Not emailed')
        // the confirmation's preview opens the email of the role just invited (it always opened the Owner one)
        ->toContain('href="'.e(route('app.owners.invite.preview', ['role' => $role])).'"');
})->with([
    'owner' => ['owner', ':org has invited you to your owner portal on Vyrobel'],
    'property manager' => ['manager', ':org has invited you to Vyrobel as Hotel Manager'],
    'accountant' => ['accountant', ':org has invited you to Vyrobel as Accountant'],
]);

it('⚠️⚠️ a mail server that refuses the email: the invite is saved, recorded "failed", and the operator is told THAT — not "already has an account"', function () {
    oidFailingMailServer();
    Log::spy();
    $s = seedScenario(1);

    oidInvite($s, 'refused@probe-inbox.net', 'accountant')
        ->assertSessionHas('owners_notice', 'Invite saved for refused@probe-inbox.net, but the email could not be sent just now, so they haven’t been told. Use Resend in a few minutes.')
        ->assertSessionMissing('owners_error')
        ->assertSessionHas('owner_invite_sent', fn (array $sent): bool => $sent['mail'] === 'failed' && $sent['mail_sends'] === false);
    $invite = OwnerInvite::query()->where('email', 'refused@probe-inbox.net')->sole();
    expect($invite->mail_status)->toBe(OwnerInvite::MAIL_FAILED)->and($invite->status)->toBe('pending');

    // the log names the invite, never the address (#28)
    Log::shouldHaveReceived('warning')->withArgs(fn (string $msg, array $ctx): bool => str_contains($msg, 'could not be sent')
        && $ctx['invite'] === (string) $invite->id && ! str_contains(json_encode($ctx), 'refused@probe-inbox.net'))->once();

    $page = (string) $this->actingAs(operatorUser($s, [], 'Property Owner'))->get(route('app.owners'))->assertOk()->getContent();
    expect($page)->toContain('Email failed ')->toContain('use Resend')
        // the confirmation dialog's own failed sentence (the page notice says "could not be sent" too, so the dialog is read by its note)
        ->toContain('the email could not be sent just now')->toContain('in a few minutes, or cancel the invite there.')->not->toContain('We emailed');
});

it('⚠️ a local mail catcher that is down while email is off records "not sent" — never a "failed" whose Resend is refused', function () {
    // email off: `smtp` on this machine (a catcher such as Mailpit — never a real send), and nothing listening on its port
    config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 9, 'timeout' => 2]]);
    $root = Mail::getFacadeRoot();
    $manager = $root instanceof MailFake ? $root->manager : $root;
    Mail::swap($manager);
    $manager->purge('smtp');
    $s = seedScenario(1);

    oidInvite($s, 'catcher@probe-inbox.net')->assertSessionHas('owners_notice', 'Invite saved for catcher@probe-inbox.net. Email isn’t being sent from Vyrobel yet, so they haven’t been told.');
    expect(OwnerInvite::query()->where('email', 'catcher@probe-inbox.net')->sole()->mail_status)->toBe(OwnerInvite::MAIL_NOT_SENT);
});

it('⚠️⚠️ an address that can never receive email is recorded "undeliverable" — never "sent", even with email on', function () {
    emailIsBeingSent();
    $s = seedScenario(1);

    oidInvite($s, 'nobody@owner.example')->assertSessionHas('owners_notice', 'Invite saved for nobody@owner.example, but that address can’t receive email, so nothing was sent. Check the address, cancel this invite and invite the right one.')
        ->assertSessionHas('owner_invite_sent', fn (array $sent): bool => $sent['mail'] === 'undeliverable' && $sent['mail_sends'] === false);
    $invite = OwnerInvite::query()->where('email', 'nobody@owner.example')->sole();
    expect($invite->mail_status)->toBe(OwnerInvite::MAIL_UNDELIVERABLE);

    $page = (string) $this->actingAs(operatorUser($s, [], 'Property Owner'))->get(route('app.owners'))->assertOk()->getContent();
    expect($page)->toContain('Not emailed — this address can’t receive email')->toContain('that address can’t receive email')
        ->toContain('then cancel this invite in')->not->toContain('Emailed ');   // ← the dialog's own undeliverable note

    // Resend says the same — never "Invite re-sent" for an address nothing can reach
    $this->actingAs(operatorUser($s, [], 'Property Owner'))->post(route('app.owners.invites.resend', $invite->id), ['current_password' => 'password'])
        ->assertSessionHas('owners_error', 'nobody@owner.example can’t receive email, so nothing was sent. Check the address, cancel this invite and invite the right one.')
        ->assertSessionMissing('owners_notice');
});

it('⚠️ a resend the mail server refuses says so — never "Invite re-sent" — and the invite records "failed"', function () {
    emailIsBeingSent();
    $s = seedScenario(1);
    oidInvite($s, 'again@probe-inbox.net')->assertSessionHasNoErrors();
    $invite = OwnerInvite::query()->where('email', 'again@probe-inbox.net')->sole();
    expect($invite->mail_status)->toBe(OwnerInvite::MAIL_SENT);

    oidFailingMailServer();
    $this->actingAs(operatorUser($s, [], 'Property Owner'))->post(route('app.owners.invites.resend', $invite->id), ['current_password' => 'password'])
        ->assertSessionHas('owners_error', 'The email to again@probe-inbox.net could not be sent just now — nothing was delivered. Try Resend again in a few minutes.')
        ->assertSessionMissing('owners_notice');
    expect($invite->fresh()->mail_status)->toBe(OwnerInvite::MAIL_FAILED);
});
