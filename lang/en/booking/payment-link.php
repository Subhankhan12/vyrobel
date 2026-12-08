<?php

// resources/views/booking/payment-link.blade.php — where a guest returns from a payment link the hotel sent (Release 2 · A8).

return [
    'heading_paid' => 'Thank you',
    'body_paid' => 'Your card payment is with Stripe. The hotel sees it as soon as Stripe confirms it — usually within a minute. You can close this page.',
    'heading_canceled' => 'No payment was made',
    'body_canceled' => 'You left the payment page, so nothing was charged. You can open the link again while it is still valid, or ask the hotel for a new one.',
];
