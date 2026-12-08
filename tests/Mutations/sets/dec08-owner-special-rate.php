<?php

declare(strict_types=1);

// 2026-12-08 — the founder's ruling (docs/memory/briefs/RACK-FOLLOWUPS-2026-12-08.md §8, "Yes, on their booking"): the owner's
// booking page says, in plain words, when the booking was made at a nightly price typed for that booking only. One reader
// (App\Support\Pricing\BookingRateOverride) over the audit row createBooking() writes with the booking; amounts only, the owner's
// own unit only. Every mutation names the test that must go red; the tests are in tests/Feature/OwnerBookingSpecialRateTest.php.

$t = 'tests/Feature/OwnerBookingSpecialRateTest.php';
$reader = 'app/Support/Pricing/BookingRateOverride.php';
$page = 'app/Livewire/Owner/OwnerBookingDetail.php';

return [
    // ── The reader's scoping ──────────────────────────────────────────────────────────────────────
    [
        'id' => 'OWNER-RATE-M1',
        'name' => 'The reader reads every reservation\'s record in the organisation, not this one\'s',
        'file' => $reader,
        'old' => "->where('subject_id', (string) \$reservation->getKey())",
        'new' => "->where('subject_id', '!=', '')",
        'tests' => [['file' => $t, 'filter' => 'says nothing on a booking at the Rates price']],
    ],
    [
        'id' => 'OWNER-RATE-M2',
        'name' => 'The reader reads another organisation\'s rows that name this reservation',
        'file' => $reader,
        'old' => "->where('organization_id', \$organizationId)",
        'new' => "->where('organization_id', '!=', '')",
        'tests' => [['file' => $t, 'filter' => 'reads only the reservation']],
    ],
    [
        'id' => 'OWNER-RATE-M3',
        'name' => 'The reader reads with no tenant context, or another organisation\'s',
        'file' => $reader,
        'old' => 'if ($context === null || $context !== $organizationId) {',
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'reads only the reservation']],
    ],
    [
        'id' => 'OWNER-RATE-M4',
        'name' => 'The reader reads rows recorded under any action',
        'file' => $reader,
        'old' => "->where('action', self::ACTION)",
        'new' => "->where('action', '!=', '')",
        'tests' => [['file' => $t, 'filter' => 'reads only the reservation']],
    ],
    [
        'id' => 'OWNER-RATE-M5',
        'name' => 'The unit filter lets every line of the booking through (another owner\'s unit included)',
        'file' => $reader,
        'old' => "static fn (array \$fact): bool => \$fact['unit_id'] !== null && in_array(\$fact['unit_id'], \$unitIds, true),",
        'new' => 'static fn (array $fact): bool => true,',
        'tests' => [['file' => $t, 'filter' => 'shows each owner only their own unit']],
    ],
    [
        'id' => 'OWNER-RATE-M6',
        'name' => 'A record that names no unit is shown to every owner of the booking',
        'file' => $reader,
        'old' => "static fn (array \$fact): bool => \$fact['unit_id'] !== null && in_array(\$fact['unit_id'], \$unitIds, true),",
        'new' => "static fn (array \$fact): bool => \$fact['unit_id'] === null || in_array(\$fact['unit_id'], \$unitIds, true),",
        'tests' => [['file' => $t, 'filter' => 'shows a record that names no unit to no owner']],
    ],
    [
        'id' => 'OWNER-RATE-M7',
        'name' => 'The page reads the whole booking\'s records instead of the owner\'s own units\'',
        'file' => $page,
        'old' => '$facts = BookingRateOverride::forUnits($reservation, array_keys($labels));',
        'new' => '$facts = BookingRateOverride::forReservation($reservation);',
        'tests' => [['file' => $t, 'filter' => 'shows each owner only their own unit']],
    ],

    // ── The line's guards ────────────────────────────────────────────────────────────────────────
    [
        'id' => 'OWNER-RATE-M8',
        'name' => 'A usual price is claimed when the record has none (no price in Rates)',
        'file' => $reader,
        'old' => "'usual_minor' => is_int(\$usual) && \$usual >= 0 ? \$usual : null,",
        'new' => "'usual_minor' => is_int(\$usual) && \$usual >= 0 ? \$usual : 0,",
        'tests' => [['file' => $t, 'filter' => 'with no usual price for those nights']],
    ],
    [
        'id' => 'OWNER-RATE-M9',
        'name' => 'The page uses the usual-price sentence when there is no usual price',
        'file' => $page,
        'old' => ": 'php/livewire/owner/owner_booking_detail.booking_only_rate_no_usual',",
        'new' => ": 'php/livewire/owner/owner_booking_detail.special_rate',",
        'tests' => [['file' => $t, 'filter' => 'with no usual price for those nights']],
    ],
    [
        'id' => 'OWNER-RATE-M10',
        'name' => 'A record whose price × nights is not the stay\'s charge is stated anyway',
        'file' => $reader,
        'old' => '$nightly <= 0 || $applied !== $nightly * $nights) {',
        'new' => '$nightly <= 0) {',
        'tests' => [['file' => $t, 'filter' => 'states no figure a malformed record does not support']],
    ],
    [
        'id' => 'OWNER-RATE-M11',
        'name' => 'The stay\'s total is shown as the price a night',
        'file' => $page,
        'old' => "'nightly' => MoneyFormatter::display(\$fact['nightly_minor'], \$fact['currency']),",
        'new' => "'nightly' => MoneyFormatter::display(\$fact['applied_minor'], \$fact['currency']),",
        'tests' => [['file' => $t, 'filter' => 'tells the owner their booking was made at a special rate']],
    ],
    [
        'id' => 'OWNER-RATE-M12',
        'name' => 'The page never says the booking was made at a special rate',
        'file' => 'resources/views/livewire/owner/booking-detail.blade.php',
        'old' => "{{ \$rate['text'] }}",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => 'tells the owner their booking was made at a special rate'], ['file' => $t, 'filter' => 'shows the line to every owner-team member']],
    ],
    [
        'id' => 'OWNER-RATE-M13',
        'name' => 'The unit is never named when the owner has two units in the booking',
        'file' => $page,
        'old' => '$named = count($labels) > 1;',
        'new' => '$named = false;',
        'tests' => [['file' => $t, 'filter' => 'names the unit in front of each sentence']],
    ],
];
