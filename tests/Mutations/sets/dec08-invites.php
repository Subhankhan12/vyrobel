<?php

declare(strict_types=1);

// 2026-12-08 — his list (briefs/LIST-2026-12-08.md), the Owners invite: each invite RECORDS what happened to its email (sent /
// not sent / failed / undeliverable), the page row, the confirmation and Resend say exactly that, a mail-server failure is no
// longer reported as "may already have a Vyrobel account", and each role gets its own subject and preview. Every mutation names
// the test that must go red; they are in OwnerInviteDeliveryTest.

$t = 'tests/Feature/OwnerInviteDeliveryTest.php';
$svc = 'app/Services/OwnerInviteService.php';
$view = 'resources/views/livewire/operator/owners.blade.php';

return [
    [
        'id' => 'DEC08-INV-M1',
        'name' => 'An invite is recorded "sent" while email is off',
        'file' => $svc,
        'old' => '$realSend = MailSafetyGuard::sendingNow();',
        'new' => '$realSend = true;',
        'tests' => [['file' => $t, 'filter' => 'records "not sent" while email is off']],
    ],
    [
        'id' => 'DEC08-INV-M2',
        'name' => 'An address that can never receive email is recorded "sent"',
        'file' => $svc,
        'old' => '$undeliverable = UndeliverableRecipients::reason($email) !== null;',
        'new' => '$undeliverable = false;',
        'tests' => [['file' => $t, 'filter' => 'an address that can never receive email']],
    ],
    [
        'id' => 'DEC08-INV-M3',
        'name' => 'A mail-server failure escapes after the invite is saved (the old "may already have an account")',
        'file' => $svc,
        'old' => '} catch (TransportExceptionInterface $e) {',
        'new' => '} catch (\LogicException $e) {',
        'tests' => [['file' => $t, 'filter' => 'a mail server that refuses the email']],
    ],
    [
        'id' => 'DEC08-INV-M4',
        'name' => 'What happened to the email is not recorded on the invite',
        'file' => $svc,
        'old' => "\$invite->forceFill(['mail_status' => \$status, 'mail_status_at' => now()])->save();",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => 'records "not sent" while email is off']],
    ],
    [
        'id' => 'DEC08-INV-M5',
        'name' => 'The failure log line carries the address (#28)',
        'file' => $svc,
        'old' => "['invite' => (string) \$invite->getKey(), 'error' => class_basename(\$e)]",
        'new' => "['invite' => (string) \$invite->getKey(), 'error' => class_basename(\$e), 'to' => \$email]",
        'tests' => [['file' => $t, 'filter' => 'a mail server that refuses the email']],
    ],
    [
        'id' => 'DEC08-INV-M6',
        'name' => 'The confirmation says "We emailed" for any outcome but a failure',
        'file' => 'app/Http/Controllers/Operator/InviteOwnerController.php',
        'old' => '$mailSends = $mail === OwnerInvite::MAIL_SENT;',
        'new' => '$mailSends = $mail !== OwnerInvite::MAIL_FAILED;',
        'tests' => [['file' => $t, 'filter' => 'an address that can never receive email']],
    ],
    [
        'id' => 'DEC08-INV-M7',
        'name' => 'A mail-server failure is told as "email is off"',
        'file' => 'app/Http/Controllers/Operator/InviteOwnerController.php',
        'old' => "OwnerInvite::MAIL_FAILED => 'invite_saved_mail_failed',",
        'new' => "OwnerInvite::MAIL_FAILED => 'invite_saved_no_mail',",
        'tests' => [['file' => $t, 'filter' => 'a mail server that refuses the email']],
    ],
    [
        'id' => 'DEC08-INV-M8',
        'name' => 'A resend the mail server refuses says "Invite re-sent"',
        'file' => 'app/Http/Controllers/Operator/OwnerInviteActionController.php',
        'old' => "if (in_array(\$result['mail'], [OwnerInvite::MAIL_FAILED, OwnerInvite::MAIL_UNDELIVERABLE], true)) {",
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'a resend the mail server refuses says so']],
    ],
    [
        'id' => 'DEC08-INV-M9',
        'name' => 'Every role gets the one general subject',
        'file' => 'app/Mail/OwnerInviteMail.php',
        'old' => "\$key = in_array(\$role, ['owner', 'manager', 'accountant', 'founder'], true) ? 'subject_'.\$role : 'subject';",
        'new' => "\$key = 'subject';",
        'tests' => [['file' => $t, 'filter' => 'records "sent" only when a real mail server took it']],
    ],
    [
        'id' => 'DEC08-INV-M10',
        'name' => 'The invite row says "Emailed" for an email that never went out',
        'file' => $view,
        'old' => "@if (\$invite['mail'] === 'sent')",
        'new' => "@if (\$invite['mail'] !== null)",
        'tests' => [['file' => $t, 'filter' => 'records "not sent" while email is off']],
    ],
    [
        'id' => 'DEC08-INV-M11',
        'name' => 'The confirmation of a failed email shows the "email is off" text',
        'file' => $view,
        'old' => "@if ((\$vySent['mail'] ?? null) === 'failed')",
        'new' => '@if (false)',
        'tests' => [['file' => $t, 'filter' => 'a mail server that refuses the email']],
    ],
    [
        'id' => 'DEC08-INV-M12',
        'name' => 'The confirmation of an undeliverable address shows the "email is off" text',
        'file' => $view,
        'old' => "@elseif ((\$vySent['mail'] ?? null) === 'undeliverable')",
        'new' => '@elseif (false)',
        'tests' => [['file' => $t, 'filter' => 'an address that can never receive email']],
    ],
    [
        'id' => 'DEC08-INV-M13',
        'name' => 'The confirmation always previews the Owner email',
        'file' => $view,
        'old' => "route('app.owners.invite.preview', ['role' => in_array(\$vySent['role'] ?? null, ['owner', 'manager', 'accountant'], true) ? \$vySent['role'] : 'owner'])",
        'new' => "route('app.owners.invite.preview', ['role' => 'owner'])",
        'tests' => [['file' => $t, 'filter' => 'records "sent" only when a real mail server took it']],
    ],
    [
        'id' => 'DEC08-INV-M14',
        'name' => 'The page row never reads what happened to the email',
        'file' => 'app/Livewire/Operator/OperatorOwners.php',
        'old' => "'mail' => in_array(\$i->mail_status, [OwnerInvite::MAIL_SENT, OwnerInvite::MAIL_NOT_SENT, OwnerInvite::MAIL_FAILED, OwnerInvite::MAIL_UNDELIVERABLE], true) ? \$i->mail_status : null,",
        'new' => "'mail' => null,",
        'tests' => [['file' => $t, 'filter' => 'records "not sent" while email is off']],
    ],
    [
        'id' => 'DEC08-INV-M15',
        'name' => 'A local catcher that is down (email off) is recorded "failed" — a Resend that is then refused',
        'file' => $svc,
        'old' => '$status = $realSend ? OwnerInvite::MAIL_FAILED : OwnerInvite::MAIL_NOT_SENT;',
        'new' => '$status = OwnerInvite::MAIL_FAILED;',
        'tests' => [['file' => $t, 'filter' => 'a local mail catcher that is down']],
    ],
    [
        'id' => 'DEC08-INV-M16',
        'name' => 'A resend to an address that can never receive email is told as a mail-server failure',
        'file' => 'app/Http/Controllers/Operator/OwnerInviteActionController.php',
        'old' => '$refused = $result[\'mail\'] === OwnerInvite::MAIL_FAILED',
        'new' => '$refused = true',
        'tests' => [['file' => $t, 'filter' => 'an address that can never receive email']],
    ],
];
