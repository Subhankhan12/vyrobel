<?php

declare(strict_types=1);

// Release 2 · A8 (2026-12-08, his answer: "desk card = a Stripe payment link") — the desk's card option makes a Stripe payment page
// through FolioCardPage: bounded by what is owed, only on the organisation's ready account, counted only on Stripe's webhook; shown
// to copy while it can be paid; optionally emailed (full balance, the property's and the guest's email switches, not while mail is
// off). Tests: DeskPaymentLinkTest. ⚠️ Not mutated here: the account readiness (OperatorConnectService, its own tests) and the
// one-page-per-folio rules (FolioCardPage, set rel2-stripe-page).

$t = 'tests/Feature/DeskPaymentLinkTest.php';
$ctl = 'app/Http/Controllers/ReservationFolioActionController.php';

return [
    ['id' => 'R2-DESK-M1', 'name' => 'A link for more than is owed', 'file' => $ctl,
        'old' => '        if ($amountMinor > $balanceMinor) {',
        'new' => '        if (false) {',
        'tests' => [['file' => $t, 'filter' => 'BOUNDED: a link for more than is owed is refused']]],
    ['id' => 'R2-DESK-M2', 'name' => 'A link when nothing is owed', 'file' => $ctl,
        'old' => "        if (\$balanceMinor <= 0) {\n            return \$this->back(\$reservation->id, __('php/http/controllers/reservation_folio_action_controller.card_link_nothing_due'), refused: true);",
        'new' => "        if (false) {\n            return \$this->back(\$reservation->id, __('php/http/controllers/reservation_folio_action_controller.card_link_nothing_due'), refused: true);",
        'tests' => [['file' => $t, 'filter' => 'nothing owed → no link']]],
    ['id' => 'R2-DESK-M3', 'name' => 'Card is recorded as paid at the desk (the old manual path)', 'file' => $ctl,
        'old' => "        if (\$validated['method'] === 'card') {",
        'new' => '        if (false) {',
        'tests' => [['file' => $t, 'filter' => 'NOTHING is counted until Stripe confirms']]],
    ['id' => 'R2-DESK-M4', 'name' => 'The link is marked as a storefront page (the unpaid sweep would release the booking)', 'file' => $ctl,
        'old' => "'source' => 'desk_link'",
        'new' => "'source' => 'storefront'",
        'tests' => [['file' => $t, 'filter' => 'NOTHING is counted until Stripe confirms']]],
    ['id' => 'R2-DESK-M5', 'name' => 'The guest returns to a page that needs a sign-in', 'file' => $ctl,
        'old' => "        \$returnUrl = route('payment-link.return');",
        'new' => "        \$returnUrl = route('guest.payments');",
        'tests' => [['file' => $t, 'filter' => 'NOTHING is counted until Stripe confirms']]],
    ['id' => 'R2-DESK-M6', 'name' => 'A part of the balance is emailed as if it were the balance', 'file' => $ctl,
        'old' => '        if ($amountMinor !== $balanceMinor) {',
        'new' => '        if (false) {',
        'tests' => [['file' => $t, 'filter' => 'a PART of the balance is not emailed']]],
    ['id' => 'R2-DESK-M7', 'name' => 'A guest who turned payment emails off is emailed anyway', 'file' => $ctl,
        'old' => "            || ! GuestEmailPreferences::mayReceive(\$guest, 'payment')) {",
        'new' => '            ) {',
        'tests' => [['file' => $t, 'filter' => 'a guest who turned payment emails off is not emailed']]],
    ['id' => 'R2-DESK-M8', 'name' => 'Sent while the server\'s mail is off', 'file' => $ctl,
        'old' => "        if (config('mail.default') === 'log') {",
        'new' => '        if (false) {',
        'tests' => [['file' => $t, 'filter' => 'nothing is sent and the desk is told to send the link itself']]],
    ['id' => 'R2-DESK-M9', 'name' => 'Emailed without the tick', 'file' => $ctl,
        'old' => '        if ($emailGuest) {',
        'new' => '        if (true) {',
        'tests' => [['file' => $t, 'filter' => 'without the tick, nothing is emailed']]],
    ['id' => 'R2-DESK-M10', 'name' => 'The email\'s Pay button ignores the link', 'file' => 'app/Mail/PaymentReminderMail.php',
        'old' => "'payUrl' => \$this->paymentLinkUrl ?? route('guest.payments'),",
        'new' => "'payUrl' => route('guest.payments'),",
        'tests' => [['file' => $t, 'filter' => 'the full balance is emailed with the link as the Pay button']]],
    ['id' => 'R2-DESK-M11', 'name' => 'A closed link is still offered to copy', 'file' => 'app/Support/Payments/FolioCardPage.php',
        'old' => "|| ! is_string(\$url) || \$url === '' || ! \$page->expires_at instanceof Carbon || ! \$page->expires_at->isFuture()) {",
        'new' => "|| ! is_string(\$url) || \$url === '') {",
        'tests' => [['file' => $t, 'filter' => 'a link that has closed']]],
    ['id' => 'R2-DESK-M12', 'name' => 'The open link is never shown', 'file' => 'resources/views/livewire/reservation-detail.blade.php',
        'old' => "@if ((\$folio['card_link'] ?? null) !== null)",
        'new' => '@if (false)',
        'tests' => [['file' => $t, 'filter' => 'NOTHING is counted until Stripe confirms']]],
    ['id' => 'R2-DESK-M13', 'name' => 'The return page claims "paid" without the flag', 'file' => 'resources/views/booking/payment-link.blade.php',
        'old' => '        @if ($paid)',
        'new' => '        @if (true)',
        'tests' => [['file' => $t, 'filter' => 'the return page says what is known']]],
];
