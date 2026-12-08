<?php

// app/Mail/SubscriptionPaymentFailedMail.php — a failed subscription payment, to whoever can renew it (Release 2 · A7).

return [
    'subject_first' => 'Payment failed for :organization — please pay the open invoice',
    'subject_reminder' => 'Reminder: the subscription payment for :organization has not gone through',
];
