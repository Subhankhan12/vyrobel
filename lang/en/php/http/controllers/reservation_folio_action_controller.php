<?php

// app/Http/Controllers/ReservationFolioActionController.php — folio payments, charges, refunds and billing (flash messages).

return [
    // Release 2 · A8 — card at the desk = a Stripe payment link for the guest
    'card_link_ready' => 'Payment link ready — copy it below and send it to the guest. The payment shows here once Stripe confirms it.',
    'card_link_nothing_due' => 'Nothing is owed on this booking, so there is nothing to make a payment link for.',
    'card_link_over_balance' => 'A payment link can be for at most what is still owed: :amount.',
    'card_link_no_stripe' => 'Card payments need this workspace’s Stripe account set up and approved (Billing → card payments). Record cash or a bank transfer meanwhile.',
    'card_link_failed' => 'We couldn’t make the payment link right now — please try again in a minute.',
    'card_link_processing' => 'A card payment for this booking is already being processed. Its result will show here shortly.',
    'card_link_emailed' => 'It was also emailed to the guest.',
    'card_link_email_full_only' => 'It was not emailed: the email states the full balance, so it goes only with a link for the full balance.',
    'card_link_email_no_address' => 'It was not emailed: the guest has no email address on file.',
    'card_link_email_turned_off' => 'It was not emailed: payment emails are switched off for this property or by the guest.',
    'card_link_email_mail_off' => 'It was not emailed: email is switched off on this server for now — send the link yourself.',
    'payment_amount_invalid' => 'Enter a payment amount greater than zero.',
    'payment_recorded' => 'Payment recorded.',
    'charge_amount_invalid' => 'Enter a charge amount greater than zero.',
    'charge_added' => 'Charge added.',
    'refund_only_settled' => 'Only a settled payment can be refunded.',
    'already_fully_refunded' => 'That payment is already fully refunded.',
    'refund_amount_invalid' => 'Enter a refund amount greater than zero.',
    'refund_exceeds' => 'That refund was refused — only :amount :currency is still refundable against that payment.',
    'refund_issued' => 'Refund issued.',
    'billed_to_account' => 'Billed to :account. The balance stays owed until they pay.',
    'returned_to_guest' => 'Returned to the guest’s folio.',
    // D-HOLD-STUCK (2026-11-11)
    'hold_released' => 'Hold released — the guest\'s card was freed and nothing was charged.',
];
