<?php

// app/Support/Billing/SubscriptionStatus.php — the short label for an organisation's billing state.

return [
    'trial_days_left' => '{1} Trial · :count day left|[0,*] Trial · :count days left',
    'active' => 'Active',
    'complimentary_until' => 'Complimentary · until :date',
    'complimentary_ended' => 'Complimentary plan ended',
    'trial_ended' => 'Trial ended',
    'past_due' => 'Payment past due',
    'past_due_grace' => 'Payment failed · full access until :date',
    'past_due_read_only' => 'Payment failed · read-only',
    'canceled' => 'Canceled',
    'none' => 'No subscription',
];
