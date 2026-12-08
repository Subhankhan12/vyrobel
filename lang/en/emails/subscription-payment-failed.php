<?php

// resources/views/emails/subscription-payment-failed.blade.php — a failed subscription payment (Release 2 · A7).

return [
    'title' => 'Your subscription payment failed',
    'preheader' => 'Pay the open invoice before :date to keep full access.',
    'heading' => 'Your subscription payment failed',
    'body' => 'We could not take the subscription payment for :organization. Everything keeps working until :date, and Stripe will try the card again meanwhile. You can also pay the open invoice yourself from Billing, with the same card or a new one.',
    'after' => 'If the payment has not gone through by then, the workspace becomes read-only: you can still see everything and check out in-house guests, but new bookings, edits and the booking page stop until it is paid.',
    'cta' => 'Pay the invoice',
    'why' => 'You are receiving this because you can manage billing for this workspace.',
];
