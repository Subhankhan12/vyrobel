<?php

declare(strict_types=1);

// 2026-12-07 — the founder's two reports on booking a room: the Calendar dialog's rates (shown from Rates & Availability, one
// derivation with the charge, a nightly rate for THIS booking only, kept across Check rack and a refresh) and the New reservation
// page's "Check rack" (the rack shown on the page, never a link away to the Calendar). Every mutation names the test that must
// go red; the tests are in tests/Feature/RackPricingTest.php.

return [
    [
        'id' => 'RACK-PRICE-M1',
        'name' => 'Someone who does not manage rates can set a booking\'s nightly rate',
        'file' => 'app/Http/Controllers/Operator/ReservationCreateController.php',
        'old' => "if (\$request->user()?->can('rates.manage') !== true) {",
        'new' => 'if (false) {',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'refuses a nightly rate from someone who does not manage rates']],
    ],
    [
        'id' => 'RACK-PRICE-M2',
        'name' => 'A typed nightly rate is charged once instead of on every night',
        'file' => 'app/Support/Pricing/StayRoomCharge.php',
        'old' => 'return $nightlyMinor * $nights;',
        'new' => 'return $nightlyMinor;',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'charges a nightly rate typed for one booking on every night']],
    ],
    [
        'id' => 'RACK-PRICE-M3',
        'name' => 'The service records a booking-only rate the line is not charged',
        'file' => 'app/Services/AssignmentService.php',
        'old' => "|| \$o['nightly_minor'] <= 0 || (\$o['nights'] ?? null) !== \$nights || \$price !== \$o['nightly_minor'] * \$nights) {",
        'new' => "|| \$o['nightly_minor'] <= 0 || (\$o['nights'] ?? null) !== \$nights) {",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'refuses, in the service, a booking-only rate']],
    ],
    [
        'id' => 'RACK-PRICE-M4',
        'name' => 'A typed rate leaves no audit row',
        'file' => 'app/Services/AssignmentService.php',
        // re-anchored 2026-12-07 (the review): the audit row is now written inside the booking's transaction
        'old' => "\$this->audit->record('reservation.rate_overridden', \$reservation, ['price_minor' => \$override['rack_minor'] ?? null], ['reference' => (string) \$reservation->reference] + \$override);",
        'new' => '// (no audit row)',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'records who typed the rate'], ['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'keeps the record of a typed rate with its booking']],
    ],
    [
        'id' => 'RACK-PRICE-M5',
        'name' => 'The rate-override record carries the guest (#28)',
        'file' => 'app/Services/AssignmentService.php',
        // re-anchored 2026-12-07 (the review): the audit row's record, now written inside the transaction (M19 is the event's)
        'old' => "\$this->audit->record('reservation.rate_overridden', \$reservation, ['price_minor' => \$override['rack_minor'] ?? null], ['reference' => (string) \$reservation->reference] + \$override);",
        'new' => "\$this->audit->record('reservation.rate_overridden', \$reservation, ['price_minor' => \$override['rack_minor'] ?? null], ['reference' => (string) \$reservation->reference, 'guest' => (string) \$reservation->lead_guest_id] + \$override);",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'records who typed the rate']],
    ],
    [
        'id' => 'RACK-PRICE-M6',
        'name' => 'The nightly rate\'s upper bound is widened tenfold',
        'file' => 'app/Support/Pricing/StayRoomCharge.php',
        'old' => 'public const MAX_NIGHTLY_MINOR = 100_000_000;',
        'new' => 'public const MAX_NIGHTLY_MINOR = 1_000_000_000;',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'takes the bound itself']],
    ],
    [
        'id' => 'RACK-PRICE-M7',
        'name' => 'A typed rate that comes to the rack charge is recorded as an override anyway',
        'file' => 'app/Http/Controllers/Operator/ReservationCreateController.php',
        // re-anchored 2026-12-08: compared with the rack charge itself (null when the room type has no price)
        'old' => 'if ($overrideMinor !== $rackMinor) {',
        'new' => 'if (true) {',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'takes the bound itself']],
    ],
    [
        'id' => 'RACK-PRICE-M8',
        'name' => 'The rack charge forgets a unit\'s own price (the screens and the charge drift from Rates & Availability)',
        'file' => 'app/Support/Pricing/StayRoomCharge.php',
        'old' => "return ['rate_plan_id' => \$planId, 'total_minor' => \$own ?? \$total];",
        'new' => "return ['rate_plan_id' => \$planId, 'total_minor' => \$total];",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'has one, and charges it']],
    ],
    [
        'id' => 'RACK-PRICE-M9',
        'name' => 'A stay read night by night prefers the type price over the unit\'s own',
        'file' => 'app/Support/Pricing/NightlyRate.php',
        'old' => '$nights[$day] = $own[$day] ?? $type[$day] ?? null;',
        'new' => '$nights[$day] = $type[$day] ?? $own[$day] ?? null;',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'reads a stay night by night']],
    ],
    [
        'id' => 'RACK-PRICE-M10',
        'name' => 'The Calendar dialog stops showing the nightly rate from Rates & Availability',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => "'nightly_display' => \$spread !== null ? StayRoomCharge::label(\$spread, \$currency) : '',",
        'new' => "'nightly_display' => '',",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'shows on the Calendar dialog the rates set in Rates']],
    ],
    [
        'id' => 'RACK-PRICE-M11',
        'name' => 'A typed rate reaches the Calendar dialog of someone who does not manage rates',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '$rateMinor = $canSetPrice && is_string($rateParam) ? StayRoomCharge::nightly($rateParam) : null;',
        'new' => '$rateMinor = is_string($rateParam) ? StayRoomCharge::nightly($rateParam) : null;',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'keeps a typed rate across Check rack and a refresh']],
    ],
    [
        'id' => 'RACK-PRICE-M12',
        'name' => 'The way back into the dialog (Set price / Apply season) drops the typed rate',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => "'rate' => self::rate(\$request->input('return_rate')),",
        'new' => "'rate' => null,",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'keeps a typed rate across Check rack and a refresh']],
    ],
    [
        'id' => 'RACK-PRICE-M13',
        'name' => 'The New reservation page shows no rack for the stay',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => '? $this->stayRack($property, $checkIn, $checkOut) : [];',
        'new' => '? [] : [];',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'shows the rack for the stay on the New reservation page']],
    ],
    [
        'id' => 'RACK-PRICE-M14',
        'name' => 'The page\'s rack says no price on every night',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => "'price' => \$price !== null && \$plan !== null ? MoneyFormatter::display(\$price, (string) \$plan->currency) : null,",
        'new' => "'price' => null,",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'shows the rack for the stay on the New reservation page']],
    ],
    [
        'id' => 'RACK-PRICE-M15',
        'name' => 'The page\'s rack never says a night is full',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => "'left' => max(0, (int) \$left),",
        'new' => "'left' => 1,",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'says Full on a night with nothing left']],
    ],
    [
        'id' => 'RACK-PRICE-M16',
        'name' => 'The New reservation page gives the nightly rate box to everyone',
        'file' => 'resources/views/livewire/operator/new-reservation.blade.php',
        // re-anchored 2026-12-08: the box is shown for a room type with a price OR a main plan (a booking-only price on no price)
        'old' => "@if (\$canSetPrice && collect(\$roomTypes)->contains(fn (array \$__r): bool => \$__r['priced'] || \$__r['has_plan']))",
        'new' => "@if (collect(\$roomTypes)->contains(fn (array \$__r): bool => \$__r['priced'] || \$__r['has_plan']))",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'gives the New reservation page the same booking-only rate box']],
    ],
    [
        'id' => 'RACK-PRICE-M17',
        'name' => 'The page\'s nightly rate box no longer starts at the rack rate',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => "\$planNightly[\$p['id']] = \$this->uniformInput(StayRoomCharge::nights(\$p['id'], null, \$checkIn, \$checkOut));",
        'new' => "\$planNightly[\$p['id']] = '';",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'gives the New reservation page the same booking-only rate box']],
    ],
    [
        'id' => 'RACK-PRICE-M18',
        'name' => 'A refused booking forgets the typed nightly rate',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => "'nightlyRate' => auth()->user()?->can('rates.manage') === true ? \$text('nightly_rate', 20) : '',",
        'new' => "'nightlyRate' => '',",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'brings a refused booking']],
    ],
    [
        'id' => 'RACK-PRICE-M19',
        'name' => 'The rate-override business event carries the guest (#28)',
        'file' => 'app/Services/AssignmentService.php',
        'old' => "\$this->domainEvents->record('reservation.rate_overridden', \$reservation, ['reference' => (string) \$reservation->reference] + \$override);",
        'new' => "\$this->domainEvents->record('reservation.rate_overridden', \$reservation, ['reference' => (string) \$reservation->reference, 'guest' => (string) \$reservation->lead_guest_id] + \$override);",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'records who typed the rate']],
    ],
    [
        'id' => 'RACK-PRICE-M20',
        'name' => 'The Calendar dialog skips a unit\'s own price (the batch read is ignored)',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => "\$form['check_out'], '', isset(\$ownPriced[\$planId][\$unitId]))['total_minor'];",
        'new' => "\$form['check_out'], '', false)['total_minor'];",
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'shows a unit’s own price']],
    ],
    [
        'id' => 'RACK-PRICE-M21',
        'name' => 'The Calendar dialog asks for a unit\'s own price once per free unit again',
        'file' => 'app/Support/Pricing/StayRoomCharge.php',
        'old' => '$own = $ownPriceInStay === false ? null : NightlyRate::stayTotalForUnit(',
        'new' => '$own = NightlyRate::stayTotalForUnit(',
        'tests' => [['file' => 'tests/Feature/RackPricingTest.php', 'filter' => 'asks once which units have a price of their own']],
    ],
];
