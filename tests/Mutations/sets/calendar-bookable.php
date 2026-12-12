<?php

declare(strict_types=1);

// Mutation set calendar-bookable — the Calendar's SECOND pass (2026-10-04, the founder: "on this page there is functionality issues.
// it is not possible to do reservation. Fix it … And if there's any other issue on this page"). 🔬 On production his working
// property had no rooms, his other one had no price on any night, and the €200 "Winter" season he saved was never applied; the
// Calendar's dialog offered only a link away. Now a missing price is set, and a saved season applied, from inside the dialog (each
// back into it on the same stay), a property with no rooms offers the ones that have some, a booking made here comes back here,
// the grid marks the nights it cannot sell, drag-to-move is offered only to whoever may move a booking, and the room-type filter is
// kept. Run with `php tests/Mutations/run.php --set=calendar-bookable`.
// ⚠️ The dialog's script (the Apply view opening and closing with focus, the price check before it posts, the name kept across
// each round trip, the back-button reload) is JavaScript: browser-verified on the walk, not proven here. The styles are not either.

$test = 'tests/Feature/CalendarBookableTest.php';

return [
    [
        'id' => 'CB-M1',
        'name' => 'a price set from the Calendar goes to the Rates page again (the token is not recognised)',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '        return $request->input(\'return\') === self::TOKEN;',
        'new' => '        return false;',
        'tests' => [['file' => $test, 'filter' => 'comes back into the dialog after the price is set']],
    ],
    [
        'id' => 'CB-M2',
        'name' => 'the Rates write no longer knows the Calendar\'s dialog',
        'file' => 'app/Http/Controllers/Operator/RateActionController.php',
        'old' => '        return $this->returnsToWizard($request) || CalendarReturn::wanted($request);',
        'new' => '        return $this->returnsToWizard($request);',
        'tests' => [['file' => $test, 'filter' => 'comes back into the dialog after the price is set']],
    ],
    [
        'id' => 'CB-M3',
        'name' => 'the way back forgets the stay\'s check-in',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '            \'ci\' => self::date($request->input(\'return_check_in\')),',
        'new' => '            \'ci\' => null,',
        'tests' => [['file' => $test, 'filter' => 'comes back into the dialog after the price is set']],
    ],
    [
        'id' => 'CB-M4',
        'name' => 'the way back loses the guest\'s name (the tab is not asked for it)',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '            \'kept\' => 1,',
        'new' => '            \'kept\' => null,',
        'tests' => [['file' => $test, 'filter' => 'comes back into the dialog after the price is set']],
    ],
    [
        'id' => 'CB-M5',
        'name' => 'a refused price comes back as a success line',
        'file' => 'app/Http/Controllers/Operator/RateActionController.php',
        'old' => '            return redirect()->to(CalendarReturn::dialog($request))->with($refused ? \'calendar_dialog_error\' : \'calendar_dialog_ok\', $message);',
        'new' => '            return redirect()->to(CalendarReturn::dialog($request))->with($refused ? \'calendar_dialog_ok\' : \'calendar_dialog_error\', $message);',
        'tests' => [['file' => $test, 'filter' => 'refuses a price it cannot read back inside the dialog']],
    ],
    [
        'id' => 'CB-M6',
        'name' => 'a hand-made id rides the way back into the address',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '        return is_string($value) && preg_match(\'/^[0-9A-Za-z]{26}$/\', $value) === 1 ? $value : null;',
        'new' => '        return is_string($value) ? $value : null;',
        'tests' => [['file' => $test, 'filter' => 'keeps the way back clean']],
    ],
    [
        'id' => 'CB-M7',
        'name' => 'any number of nights rides the way back',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '            \'days\' => in_array($days, self::RANGES, true) ? $days : null,',
        'new' => '            \'days\' => $days === false ? null : $days,',
        'tests' => [['file' => $test, 'filter' => 'keeps the way back clean']],
    ],
    [
        'id' => 'CB-M8',
        'name' => 'any source rides the way back',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '            \'source\' => is_string($source) && array_key_exists($source, self::SOURCES) ? $source : null,',
        'new' => '            \'source\' => is_string($source) ? $source : null,',
        'tests' => [['file' => $test, 'filter' => 'keeps the way back clean']],
    ],
    [
        'id' => 'CB-M9',
        'name' => 'any number of adults rides the way back',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '        $adults = filter_var($request->input(\'return_adults\'), FILTER_VALIDATE_INT, [\'options\' => [\'min_range\' => 1, \'max_range\' => 12]]);',
        'new' => '        $adults = filter_var($request->input(\'return_adults\'), FILTER_VALIDATE_INT);',
        'tests' => [['file' => $test, 'filter' => 'keeps the way back clean']],
    ],
    [
        'id' => 'CB-M10',
        'name' => 'one night is "these 1 night" again',
        'file' => 'app/Http/Controllers/Operator/RateActionController.php',
        'old' => '                $set = $nights === 1',
        'new' => '                $set = false',
        'tests' => [['file' => $test, 'filter' => 'names one night as one night']],
    ],
    [
        'id' => 'CB-M11',
        'name' => '"Pick a unit to continue" again above the unit already picked',
        'file' => 'app/Http/Controllers/Operator/RateActionController.php',
        'old' => 'CalendarReturn::wanted($request) ? $set : $set.\' \'.__(\'php/http/controllers/operator/rate_action_controller.pick_unit_to_continue\')',
        'new' => '$set.\' \'.__(\'php/http/controllers/operator/rate_action_controller.pick_unit_to_continue\')',
        'tests' => [['file' => $test, 'filter' => 'comes back into the dialog after the price is set']],
    ],
    [
        'id' => 'CB-M12',
        'name' => 'the dialog no longer says the clicked unit is picked',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '{{ $__rnr[\'ok\'] }}{{ $__rnrPre !== null ? \' \'.__(\'livewire/operator/partials/rack-new-reservation.unit_picked\'',
        'new' => '{{ $__rnr[\'ok\'] }}{{ false ? \' \'.__(\'livewire/operator/partials/rack-new-reservation.unit_picked\'',
        'tests' => [['file' => $test, 'filter' => 'comes back into the dialog after the price is set']],
    ],
    [
        'id' => 'CB-M13',
        'name' => 'a refusal inside the dialog is a quiet success line',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '                    {{-- what a price set or a season applied from here said — inside the dialog it came back to --}}
                    @if ($__rnr[\'error\'] !== null)
                        <p class="vy-rnr-msg is-err" role="alert">{{ $__rnr[\'error\'] }}</p>',
        'new' => '                    {{-- what a price set or a season applied from here said — inside the dialog it came back to --}}
                    @if ($__rnr[\'error\'] !== null)
                        <p class="vy-rnr-msg is-ok" role="status">{{ $__rnr[\'error\'] }}</p>',
        'tests' => [['file' => $test, 'filter' => 'refuses a price it cannot read back inside the dialog']],
    ],
    [
        'id' => 'CB-M14',
        'name' => 'Set price offered to whoever cannot set one',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '                                        @if ($__rnr[\'can_set_price\'])
                                            {{-- ⚠️⚠️ THE STAY\'S MISSING PRICE, SET HERE',
        'new' => '                                        @if (true)
                                            {{-- ⚠️⚠️ THE STAY\'S MISSING PRICE, SET HERE',
        'tests' => [['file' => $test, 'filter' => 'keeps the price controls from whoever cannot set one']],
    ],
    [
        'id' => 'CB-M15',
        'name' => 'Set price forgets the stay to come back to',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '                                                @include(\'livewire.operator.partials.calendar-return-fields\', [\'__stay\' => true])
                                                @if ($w[\'seasons\'] === [])',
        // re-anchored 2026-12-08: the line after it is now the "or set it in Rates" line, not the price box
        'new' => '                                                @include(\'livewire.operator.partials.calendar-return-fields\', [\'__stay\' => false])
                                                @if ($w[\'seasons\'] === [])',
        'tests' => [['file' => $test, 'filter' => 'sets a missing price inside the dialog']],
    ],
    [
        'id' => 'CB-M16',
        'name' => 'the unit clicked is forgotten on the way back',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '            \'clicked\' => collect($waiting)->contains(fn (array $w): bool => in_array($preselect, $w[\'unit_ids\'], true)) ? $preselect : \'\',',
        'new' => '            \'clicked\' => \'\',',
        'tests' => [['file' => $test, 'filter' => 'sets a missing price inside the dialog']],
    ],
    [
        'id' => 'CB-M17',
        'name' => 'the way back never carries the unit',
        'file' => 'resources/views/livewire/operator/partials/calendar-return-fields.blade.php',
        // re-anchored 2026-12-08: the unit is now the booking form's own, else the clicked one
        'old' => '    @if ($__retUnit !== \'\')
        <input type="hidden" name="return_unit"',
        'new' => '    @if (false)
        <input type="hidden" name="return_unit"',
        'tests' => [['file' => $test, 'filter' => 'sets a missing price inside the dialog']],
    ],
    [
        'id' => 'CB-M18',
        'name' => 'the clicked unit\'s room type no longer comes first',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '        usort($waiting, fn (array $a, array $b): int => (int) in_array($preselect, $b[\'unit_ids\'], true) <=> (int) in_array($preselect, $a[\'unit_ids\'], true));',
        'new' => '        // unsorted',
        'tests' => [['file' => $test, 'filter' => 'puts the room type of the unit clicked first']],
    ],
    [
        'id' => 'CB-M19',
        'name' => 'a saved season is never mentioned in the dialog',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '            \'seasons\' => $planId !== \'\' ? SavedSeasonOffer::forStay($planId, $checkIn, $checkOut, withFacts: $canSetPrice) : [],',
        'new' => '            \'seasons\' => [],',
        'tests' => [['file' => $test, 'filter' => 'offers a saved season that covers the stay']],
    ],
    [
        'id' => 'CB-M20',
        'name' => 'Apply offered to whoever cannot apply a season',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '                                                @if ($__rnr[\'can_set_price\'])
                                                    <button type="button" class="vy-btn vy-btn--accent vy-rnr-season-go"',
        'new' => '                                                @if (true)
                                                    <button type="button" class="vy-btn vy-btn--accent vy-rnr-season-go"',
        'tests' => [['file' => $test, 'filter' => 'keeps Apply from whoever cannot apply a season']],
    ],
    [
        'id' => 'CB-M21',
        'name' => 'the season\'s Apply forgets the stay to come back to',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '                        @include(\'livewire.operator.partials.calendar-return-fields\', [\'__stay\' => true])
                        <button type="button" class="vy-btn vy-btn--ghost" id="vy-rnr-back-',
        'new' => '                        @include(\'livewire.operator.partials.calendar-return-fields\', [\'__stay\' => false])
                        <button type="button" class="vy-btn vy-btn--ghost" id="vy-rnr-back-',
        'tests' => [['file' => $test, 'filter' => 'with the way back into the dialog']],
    ],
    [
        'id' => 'CB-M22',
        'name' => 'a season applied from the Calendar lands on the Rates page',
        'file' => 'app/Http/Controllers/Operator/SeasonActionController.php',
        'old' => '        if ($this->fromWizard($request) || CalendarReturn::wanted($request)) {',
        'new' => '        if ($this->fromWizard($request)) {',
        'tests' => [['file' => $test, 'filter' => 'applies the season from the dialog and comes back into it']],
    ],
    [
        'id' => 'CB-M23',
        'name' => '"Pick a unit to continue" again after a season, above the unit already picked',
        'file' => 'app/Http/Controllers/Operator/SeasonActionController.php',
        'old' => '                if ($missing <= 0 && CalendarReturn::wanted($request)) {',
        'new' => '                if (false) {',
        'tests' => [['file' => $test, 'filter' => 'applies the season from the dialog and comes back into it']],
    ],
    [
        'id' => 'CB-M24',
        'name' => 'a paused workspace\'s refusal is said as a success',
        'file' => 'app/Http/Controllers/Operator/SeasonActionController.php',
        'old' => '            return redirect()->to(CalendarReturn::dialog($request))->with(\'calendar_dialog_error\', $message);',
        'new' => '            return redirect()->to(CalendarReturn::dialog($request))->with(\'calendar_dialog_ok\', $message);',
        'tests' => [['file' => $test, 'filter' => 'refuses the season from the dialog while the workspace is paused']],
    ],
    [
        'id' => 'CB-M25',
        'name' => 'the dialog\'s refusal is lost when the dialog cannot open',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '            $dialogSaid = $newRes[\'open\'] ? null : ($dialogError ?? $dialogOk);',
        'new' => '            $dialogSaid = null;',
        'tests' => [['file' => $test, 'filter' => 'refuses the season from the dialog while the workspace is paused']],
    ],
    [
        'id' => 'CB-M26',
        'name' => 'a property with no rooms names no other property in the dialog',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '            \'others\' => $rooms === 0 ? BookableProperties::elsewhere($propertyId) : [],',
        'new' => '            \'others\' => [],',
        'tests' => [['file' => $test, 'filter' => 'offers the properties with rooms when this one has none']],
    ],
    [
        'id' => 'CB-M27',
        'name' => 'the empty Calendar names no other property',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '            \'elsewhere\' => $noRooms !== null ? BookableProperties::elsewhere((string) $property->getKey()) : [],',
        'new' => '            \'elsewhere\' => [],',
        'tests' => [['file' => $test, 'filter' => 'gives the empty Calendar a way forward']],
    ],
    [
        'id' => 'CB-M28',
        'name' => 'the empty Calendar has no way to the Units page',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '                    <a class="vy-btn vy-btn--ghost" href="{{ route(\'app.units\') }}">{{ __(\'livewire/reservation-rack.go_to_units\') }}</a>',
        'new' => '',
        'tests' => [['file' => $test, 'filter' => 'gives the empty Calendar a way forward']],
    ],
    [
        'id' => 'CB-M29',
        'name' => 'a booking made on the Calendar lands on the full form\'s done screen again',
        'file' => 'app/Http/Controllers/Operator/ReservationCreateController.php',
        'old' => '        if (CalendarReturn::wanted($request)) {
            return redirect()->to(CalendarReturn::window($request))',
        'new' => '        if (false) {
            return redirect()->to(CalendarReturn::window($request))',
        'tests' => [['file' => $test, 'filter' => 'brings a booking made from the Calendar back to the Calendar']],
    ],
    [
        'id' => 'CB-M30',
        'name' => 'the booking made is not handed to the Calendar to open',
        'file' => 'app/Http/Controllers/Operator/ReservationCreateController.php',
        'old' => '                ->with(\'calendar_created\', (string) $reservation->getKey());',
        'new' => '                ->with(\'calendar_created_x\', (string) $reservation->getKey());',
        'tests' => [['file' => $test, 'filter' => 'brings a booking made from the Calendar back to the Calendar']],
    ],
    [
        'id' => 'CB-M31',
        'name' => 'no way to open the booking just made',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '@if ($created !== null && $canOpenReservations) <a class="vy-rnr-link" href="{{ route(\'app.reservations.show\', $created) }}">{{ __(\'livewire/reservation-rack.open_it\') }}</a>@endif',
        'new' => '',
        'tests' => [['file' => $test, 'filter' => 'brings a booking made from the Calendar back to the Calendar']],
    ],
    [
        'id' => 'CB-M32',
        'name' => 'a booking from the dialog carries no way back',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        // re-anchored 2026-12-08: the booking form now carries the stay and its own unit, for a refusal to come back to the dialog
        'old' => '                                    @include(\'livewire.operator.partials.calendar-return-fields\', [\'__stay\' => true, \'__unit\' => $u[\'unit_id\']])',
        'new' => '',
        'tests' => [['file' => $test, 'filter' => 'sends each booking from the dialog with the way back to this Calendar']],
    ],
    [
        'id' => 'CB-M33',
        'name' => 'the way back names somewhere else',
        'file' => 'resources/views/livewire/operator/partials/calendar-return-fields.blade.php',
        'old' => '<input type="hidden" name="return" value="{{ \\App\\Support\\Operator\\CalendarReturn::TOKEN }}">',
        'new' => '<input type="hidden" name="return" value="list">',
        'tests' => [['file' => $test, 'filter' => 'sends each booking from the dialog with the way back to this Calendar']],
    ],
    [
        'id' => 'CB-M34',
        'name' => 'the nights with no price are not marked',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '                if (! $d[\'past\'] && ($rtAvailability[$d[\'date\']] ?? 0) >= 1 && ! isset($priced[$d[\'date\']])) {',
        'new' => '                if (false) {',
        'tests' => [['file' => $test, 'filter' => 'marks the nights with rooms free but no price']],
    ],
    [
        'id' => 'CB-M35',
        'name' => 'every night with a room is marked, priced or not',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '                if (! $d[\'past\'] && ($rtAvailability[$d[\'date\']] ?? 0) >= 1 && ! isset($priced[$d[\'date\']])) {',
        'new' => '                if (! $d[\'past\'] && ($rtAvailability[$d[\'date\']] ?? 0) >= 1) {',
        'tests' => [['file' => $test, 'filter' => 'says nothing about prices when every night in view has one']],
    ],
    [
        'id' => 'CB-M36',
        'name' => 'the marked night does not look marked',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '@if ($__noPrice) is-noprice @endif',
        'new' => '',
        'tests' => [['file' => $test, 'filter' => 'marks the nights with rooms free but no price']],
    ],
    [
        'id' => 'CB-M37',
        'name' => 'the grid does not say why nights cannot be booked',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '            @if ($priceNote !== null)
                <p class="vy-rack-pricenote',
        'new' => '            @if (false)
                <p class="vy-rack-pricenote',
        'tests' => [['file' => $test, 'filter' => 'marks the nights with rooms free but no price']],
    ],
    [
        'id' => 'CB-M38',
        'name' => 'the saved season is not named beside the nights it would price',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '\'last\' => (string) $last]), \'seasons\' => array_values($seasons)];',
        'new' => '\'last\' => (string) $last]), \'seasons\' => []];',
        'tests' => [['file' => $test, 'filter' => 'names a saved season beside the unpriced nights']],
    ],
    [
        'id' => 'CB-M39',
        'name' => 'the nights already gone look like any other',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '                \'past\' => $date->toDateString() < $today,',
        'new' => '                \'past\' => false,',
        'tests' => [['file' => $test, 'filter' => 'greys the nights before the property']],
    ],
    [
        'id' => 'CB-M40',
        'name' => 'drag-to-move offered to whoever cannot move a booking',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '        $canMove = ! app(OperatorWorkspace::class)->isReadOnly() && (bool) auth()->user()?->can(\'reservations.assign\');',
        'new' => '        $canMove = ! app(OperatorWorkspace::class)->isReadOnly();',
        'tests' => [['file' => $test, 'filter' => 'offers drag-to-move only to someone who may move a booking']],
    ],
    [
        'id' => 'CB-M41',
        'name' => 'the drop targets drawn for whoever cannot move',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '                                            @if ($canMove && $unit[\'state\'] === \'active\')',
        'new' => '                                            @if (! $readOnly && $unit[\'state\'] === \'active\')',
        'tests' => [['file' => $test, 'filter' => 'offers drag-to-move only to someone who may move a booking']],
    ],
    [
        'id' => 'CB-M42',
        'name' => 'the bars draggable for whoever cannot move',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '@if ($canMove) draggable="true"',
        'new' => '@if (true) draggable="true"',
        'tests' => [['file' => $test, 'filter' => 'offers drag-to-move only to someone who may move a booking']],
    ],
    [
        'id' => 'CB-M43',
        'name' => '"Drag a booking" told to whoever cannot move',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '                    @if ($canMove)
                        <p class="vy-rack-hint">{!! __(\'livewire/reservation-rack.hint_drag\') !!}',
        'new' => '                    @if (! $readOnly)
                        <p class="vy-rack-hint">{!! __(\'livewire/reservation-rack.hint_drag\') !!}',
        'tests' => [['file' => $test, 'filter' => 'offers drag-to-move only to someone who may move a booking']],
    ],
    [
        'id' => 'CB-M44',
        'name' => 'a refused move is not marked',
        'file' => 'app/Http/Controllers/FrontDeskActionController.php',
        'old' => '        return $refused ? $redirect->with(\'calendar_refused\', true) : $redirect;',
        'new' => '        return $redirect;',
        'tests' => [['file' => $test, 'filter' => 'shows a refused move as an error']],
    ],
    [
        'id' => 'CB-M45',
        'name' => 'a refused move looks like one that worked',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '<div class="vy-flash{{ $refused ? \' is-err\' : \'\' }} vy-rack-notice vy-fade" role="{{ $refused ? \'alert\' : \'status\' }}">',
        'new' => '<div class="vy-flash vy-rack-notice vy-fade" role="status">',
        'tests' => [['file' => $test, 'filter' => 'shows a refused move as an error']],
    ],
    [
        'id' => 'CB-M46',
        'name' => 'a filter from somewhere else empties the grid ("No room types")',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '        if (! $allRoomTypes->contains(fn (RoomType $rt): bool => (string) $rt->id === $filterRt)) {',
        'new' => '        if (false) {',
        'tests' => [['file' => $test, 'filter' => 'because of a filter from somewhere else']],
    ],
    [
        'id' => 'CB-M47',
        'name' => 'the arrows drop the filter',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '<a class="vy-icobtn" href="?start={{ $window[\'prev\'] }}&days={{ $window[\'selected_days\'] }}{{ $window[\'rt_q\'] }}"',
        'new' => '<a class="vy-icobtn" href="?start={{ $window[\'prev\'] }}&days={{ $window[\'selected_days\'] }}"',
        'tests' => [['file' => $test, 'filter' => 'keeps the room-type filter on every way round the Calendar']],
    ],
    [
        'id' => 'CB-M48',
        'name' => 'choosing a filter drops 7/14/30',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        // 2026-10-24 re-aimed: the room-type filter pass (2026-10-21) put its icon between the field and the select
        'old' => '                        <input type="hidden" name="days" value="{{ $window[\'selected_days\'] }}">
                        <svg class="vy-rack-filter-ico"',
        'new' => '                        <svg class="vy-rack-filter-ico"',
        'tests' => [['file' => $test, 'filter' => 'keeps the room-type filter on every way round the Calendar']],
    ],
    [
        'id' => 'CB-M49',
        'name' => '"Check rack" drops the filter',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '                            <input type="hidden" name="rt" value="{{ $window[\'rt\'] }}">',
        'new' => '',
        'tests' => [['file' => $test, 'filter' => 'keeps the filter through the dialog and through a move']],
    ],
    [
        'id' => 'CB-M50',
        'name' => 'a move drops the filter',
        'file' => 'app/Support/Operator/CalendarReturn.php',
        'old' => '            \'rt\' => self::id($request->input(\'return_rt\')),',
        'new' => '            \'rt\' => null,',
        'tests' => [['file' => $test, 'filter' => 'keeps the filter through the dialog and through a move']],
    ],
    [
        'id' => 'CB-M51',
        'name' => 'Set price goes on the old dates after new ones were typed',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => 'x-bind:disabled="dirty || priceBusy === {{ $loop->index }}"',
        'new' => 'x-bind:disabled="priceBusy === {{ $loop->index }}"',
        'tests' => [['file' => $test, 'filter' => 'will not set a price or apply a season for dates changed']],
    ],
    [
        'id' => 'CB-M52',
        'name' => 'Apply opens for dates changed but not checked',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => 'id="vy-rnr-apply-{{ $season[\'id\'] }}" x-bind:disabled="dirty" ',
        'new' => 'id="vy-rnr-apply-{{ $season[\'id\'] }}" ',
        'tests' => [['file' => $test, 'filter' => 'will not set a price or apply a season for dates changed']],
    ],
    [
        'id' => 'CB-M53',
        'name' => 'a doubled quote breaks the Set price label (the slip of 2026-10-04)',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => 'x-text="priceBusy === {{ $loop->index }} ? @js(__(\'livewire/operator/partials/rack-new-reservation.setting\'))',
        'new' => 'x-text=""priceBusy === {{ $loop->index }} ? @js(__(\'livewire/operator/partials/rack-new-reservation.setting\'))',
        'tests' => [['file' => $test, 'filter' => 'has no attribute broken by a doubled quote']],
    ],
    [
        'id' => 'CB-M54',
        'name' => 'L1 — Rates offered in a paused workspace, where the write refuses',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '@if ($canSetPrice && ! $readOnly){!! $canBook ?',
        'new' => '@if ($canSetPrice){!! $canBook ?',
        'tests' => [['file' => $test, 'filter' => 'offers in the note only the ways this person has']],
    ],
    [
        'id' => 'CB-M55',
        'name' => 'L1 — "set one from New reservation" told to someone who cannot book',
        'file' => 'resources/views/livewire/reservation-rack.blade.php',
        'old' => '{!! $canBook ? __(\'livewire/reservation-rack.set_prices_or_dialog\', [\'url\' => e(route(\'app.rates\'))]) : __(\'livewire/reservation-rack.set_prices\', [\'url\' => e(route(\'app.rates\'))]) !!}',
        'new' => '{!! __(\'livewire/reservation-rack.set_prices_or_dialog\', [\'url\' => e(route(\'app.rates\'))]) !!}',
        'tests' => [['file' => $test, 'filter' => 'offers in the note only the ways this person has']],
    ],
    [
        'id' => 'CB-M56',
        'name' => 'L3 — a booking promised after a season that prices only part of the stay',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '{{ $season[\'prices\'] === $season[\'missing\'] ? __(\'livewire/operator/partials/rack-new-reservation.manager_can_apply_then_book\') : __(\'livewire/operator/partials/rack-new-reservation.manager_can_apply\') }}',
        'new' => '{{ __(\'livewire/operator/partials/rack-new-reservation.manager_can_apply_then_book\') }}',
        'tests' => [['file' => $test, 'filter' => 'promises a booking after a season only when']],
    ],
    [
        'id' => 'CB-M57',
        'name' => 'L4 — Escape in the Apply view closes the whole booking and forgets the name',
        // 2026-12-12 (D-VY28-UNSAFE-EVAL): the dialog's code is the shared vyRackNew component now
        'file' => 'resources/views/components/vy-alpine.blade.php',
        'old' => 'close() { if (this.confirmSeason) { this.closeSeason(); return; } this.open = false;',
        'new' => 'close() { this.open = false;',
        'tests' => [['file' => $test, 'filter' => 'steps back from the Apply view']],
    ],
    [
        'id' => 'CB-M58',
        'name' => 'L5 — the price boxes cannot be told apart by a screen reader',
        // ⚠️ I18N-01: the hidden " for <room type>" now lives in the label's English value; aimed at the plain label the test reads
        'file' => 'lang/en/livewire/operator/partials/rack-new-reservation.php',
        'old' => '\'price_label\' => \'Price a night<span class="vy-sr-only"> for :room_type</span>\',',
        'new' => '\'price_label\' => \'Price a night\',',
        'tests' => [['file' => $test, 'filter' => 'names each price box and its button by room type']],
    ],
    [
        'id' => 'CB-M59',
        'name' => 'L5 — the Set price buttons cannot be told apart',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => 'aria-label="{{ __(\'livewire/operator/partials/rack-new-reservation.set_price_for\', [\'room_type\' => $w[\'name\']]) }}" ',
        'new' => '',
        'tests' => [['file' => $test, 'filter' => 'names each price box and its button by room type']],
    ],
    [
        'id' => 'CB-M60',
        'name' => 'L6 — room types with no bookable unit get no way on',
        'file' => 'app/Livewire/ReservationRack.php',
        'old' => '        if (Unit::query()->bookable()->where(\'property_id\', $property->getKey())->exists()) {',
        'new' => '        if (Unit::query()->where(\'property_id\', $property->getKey())->exists()) {',
        'tests' => [['file' => $test, 'filter' => 'has room types but no unit that can take a booking']],
    ],
    [
        'id' => 'CB-M61',
        'name' => 'a message lost when the dialog comes back on a property with no rooms',
        'file' => 'resources/views/livewire/operator/partials/rack-new-reservation.blade.php',
        'old' => '                    {{-- a price or a season sent from the dialog, which came back here (the working property changed meanwhile) --}}
                    @if ($__rnr[\'error\'] !== null)',
        'new' => '                    {{-- a price or a season sent from the dialog, which came back here (the working property changed meanwhile) --}}
                    @if (true)',
        'tests' => [['file' => $test, 'filter' => 'even when the dialog comes back on a property with no rooms']],
    ],
];
