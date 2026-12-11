<?php

// App\Notifications\Owner\PayoutSentNotification — a payout was sent to the owner (or, on the manual rail, recorded as paid).

return [
    'title' => 'Payout sent',
    'context' => ':amount is on its way to your account',
    // a MANUAL payout: the management team paid from its own bank and recorded it in Vyrobel — Vyrobel moved no money
    'title_manual' => 'Payout recorded',
    'context_manual' => 'Your management team recorded :amount as paid to you by bank transfer. It comes from their bank, not through Vyrobel.',
];
