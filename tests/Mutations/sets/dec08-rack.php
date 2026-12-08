<?php

declare(strict_types=1);

// 2026-12-08 — the rack follow-ups he ruled (briefs/RACK-FOLLOWUPS-2026-12-08.md): a room type with NO price booked at a nightly
// price typed for that booking only (whoever manages rates; "Offer both, booking-only first"), a refusal from the Calendar
// dialog brought back to the dialog (D-RACK-REFUSAL-RETURN), the rack totals read from the one derivation (D-RACK-TOTAL-COPY), and
// "Back to Reservations" on the done card. Every mutation names the test that must go red; they are in RackPricingTest.

$t = 'tests/Feature/RackPricingTest.php';
$ctl = 'app/Http/Controllers/Operator/ReservationCreateController.php';

return [
    [
        'id' => 'DEC08-RACK-M1',
        'name' => 'Someone who does not manage rates may book a room type with no price',
        'file' => $ctl,
        'old' => "if (! \$priced && (\$offered['rate_plan_id'] === null || \$request->user()?->can('rates.manage') !== true)) {",
        'new' => "if (! \$priced && \$offered['rate_plan_id'] === null) {",
        'tests' => [['file' => $t, 'filter' => 'refuses a room type with no price to anyone who does not manage rates']],
    ],
    [
        'id' => 'DEC08-RACK-M2',
        'name' => 'A room type with no plan is booked anyway',
        'file' => $ctl,
        'old' => "if (! \$priced && (\$offered['rate_plan_id'] === null || \$request->user()?->can('rates.manage') !== true)) {",
        'new' => "if (! \$priced && \$request->user()?->can('rates.manage') !== true) {",
        'tests' => [['file' => $t, 'filter' => 'refuses a room type with no plan at all']],
    ],
    [
        'id' => 'DEC08-RACK-M3',
        'name' => 'A room type with no price is booked with no price typed — a booking charged nothing',
        'file' => $ctl,
        'old' => 'if ($rackMinor === null && $rateOverride === null) {',
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'refuses a room type with no price when no nightly price is typed']],
    ],
    [
        'id' => 'DEC08-RACK-M4',
        'name' => 'The record leaves out that there was no usual price',
        'file' => 'app/Services/AssignmentService.php',
        'old' => "                + ['rack_minor' => \$o['rack_minor']];",
        'new' => ';',
        'tests' => [['file' => $t, 'filter' => 'books a room type with no price at a nightly price typed for that booking only']],
    ],
    [
        'id' => 'DEC08-RACK-M5',
        'name' => 'The service refuses a booking-only price with no usual price',
        'file' => 'app/Services/AssignmentService.php',
        'old' => "(\$o['rack_minor'] !== null && (! is_int(\$o['rack_minor']) || \$o['rack_minor'] < 0))",
        'new' => "(! is_int(\$o['rack_minor']) || \$o['rack_minor'] < 0)",
        'tests' => [['file' => $t, 'filter' => 'books a room type with no price at a nightly price typed for that booking only']],
    ],
    [
        'id' => 'DEC08-RACK-M6',
        'name' => 'The Calendar dialog offers a room type with no price to everyone',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '        if ($canSetPrice) {
            foreach ($offered as $rt) {',
        'new' => '        if (true) {
            foreach ($offered as $rt) {',
        'tests' => [['file' => $t, 'filter' => 'lists a room type with no price on the Calendar dialog']],
    ],
    [
        'id' => 'DEC08-RACK-M7',
        'name' => 'The New reservation page offers a room type with no price to everyone',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => "if (! \$rt['priced'] && ! (\$canSetPrice && \$rt['has_plan'])) {",
        'new' => "if (! \$rt['priced'] && ! \$rt['has_plan']) {",
        'tests' => [['file' => $t, 'filter' => 'offers a room type with no price on the New reservation page']],
    ],
    [
        'id' => 'DEC08-RACK-M8',
        'name' => 'A refused booking from the Calendar dialog lands on the full New reservation form (D-RACK-REFUSAL-RETURN)',
        'file' => $ctl,
        'old' => 'if (! $fullForm && CalendarReturn::wanted($request)) {',
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'brings a refused booking from the Calendar dialog BACK to the dialog']],
    ],
    [
        'id' => 'DEC08-RACK-M9',
        'name' => 'A refusal on the stay\'s rules goes back to the dialog, where the override cannot be chosen',
        'file' => $ctl,
        'old' => "            return \$this->back(\$request, \$notice, NewReservation::STEP_CONFIRM, fullForm: true)
                ->with('restriction_breaches', \$e->asRecords())",
        'new' => "            return \$this->back(\$request, \$notice, NewReservation::STEP_CONFIRM)
                ->with('restriction_breaches', \$e->asRecords())",
        'tests' => [['file' => $t, 'filter' => 'still takes a refusal on the stay’s rules to the FULL form']],
    ],
    [
        'id' => 'DEC08-RACK-M10',
        'name' => '"Back to Reservations" is shown to someone the list refuses',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => "'list_url' => ReservationRead::allowed(auth()->user()) ? route('app.reservations') : null,",
        'new' => "'list_url' => route('app.reservations'),",
        'tests' => [['file' => $t, 'filter' => 'Back to Reservations']],
    ],
    [
        'id' => 'DEC08-RACK-M11',
        'name' => '"Back to Reservations" is never shown',
        'file' => 'resources/views/livewire/operator/new-reservation.blade.php',
        'old' => "@if (\$done['list_url'] !== null)",
        'new' => '@if (false)',
        'tests' => [['file' => $t, 'filter' => 'Back to Reservations']],
    ],
    [
        'id' => 'DEC08-RACK-M12',
        'name' => 'Each unit\'s booking form carries only the clicked unit for the way back',
        'file' => 'resources/views/livewire/operator/partials/calendar-return-fields.blade.php',
        'old' => "@php \$__retUnit = isset(\$__unit) && is_string(\$__unit) && \$__unit !== '' ? \$__unit : \$__rnr['clicked']; @endphp",
        'new' => "@php \$__retUnit = \$__rnr['clicked']; @endphp",
        'tests' => [['file' => $t, 'filter' => 'gives each free unit’s booking form on the Calendar dialog its OWN unit']],
    ],
    [
        'id' => 'DEC08-RACK-M13',
        'name' => 'The guest\'s name kept in the tab outlives the booking (#28)',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '            @if ($created !== null)
                {{-- a booking made from the dialog',
        'new' => '            @if (false)
                {{-- a booking made from the dialog',
        'tests' => [['file' => $t, 'filter' => 'forgets the guest’s name the dialog kept in the tab']],
    ],
    [
        'id' => 'DEC08-RACK-M14',
        'name' => 'The New reservation page\'s rack totals are no longer the charge (D-RACK-TOTAL-COPY)',
        'file' => 'app/Livewire/Operator/NewReservation.php',
        'old' => "\$rack[\$pid][\$uid] = StayRoomCharge::rack(\$rt, \$uid, \$checkIn, \$checkOut, \$pid, isset(\$unitPrices[\$pid][\$uid]) ? null : false)['total_minor'];",
        'new' => "\$rack[\$pid][\$uid] = StayRoomCharge::rack(\$rt, \$uid, \$checkIn, \$checkOut, \$pid, false)['total_minor'] + 100;",
        'tests' => [['file' => $t, 'filter' => 'shows on the New reservation page the same nightly rates and total']],
    ],
    [
        'id' => 'DEC08-RACK-M15',
        'name' => 'The summary says "At the rack rate €0.00" on a room type with no price in Rates',
        'file' => 'resources/views/livewire/operator/new-reservation.blade.php',
        'old' => 'rateMinor() !== null &amp;&amp; ! unpriced()" x-cloak>',
        'new' => 'rateMinor() !== null" x-cloak>',
        'tests' => [['file' => $t, 'filter' => 'offers a room type with no price on the New reservation page']],
    ],
];
