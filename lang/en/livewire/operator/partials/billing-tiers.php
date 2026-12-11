<?php

// resources/views/livewire/operator/partials/billing-tiers.blade.php — the Essential / Pro tier cards (paywall + Change plan).

return [
    // the key keeps its old name; the words changed 2026-12-11 — with no customers yet, "Most popular" was not true
    'most_popular' => 'Everything included',
    'per_month' => '/mo',
    'or_yearly' => 'or :yearly/yr (:monthly_equiv/mo billed yearly)',
    // a per-unit tier: the price is for each unit on the rack
    'per_unit_month' => '/unit/mo',
    'or_yearly_per_unit' => 'or :yearly/unit/yr (:monthly_equiv/unit/mo billed yearly)',
    'continue_with' => 'Continue with :plan',
];
