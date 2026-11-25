<?php

declare(strict_types=1);

use App\Actions\Reservations\CheckInReservation;
use App\Exceptions\Reservations\RoomNotReadyException;
use App\Models\PropertyPolicy;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\DatabaseTransactions;

// ⚠️⚠️ D-VY27-CHECKIN (found 2026-11-25 building VY-27; fixed the same day) — WHERE A PROPERTY ASKS FOR AN INSPECTION BY A SECOND PERSON,
// A GUEST IS CHECKED IN ONLY INTO A ROOM MARKED INSPECTED.
//
// VY-27 added the setting: the person who cleaned a room cannot also pass its inspection. But check-in never asked whether the inspection
// had happened, so the stricter process could be skipped by simply checking the guest in. Now, at such a property, check-in refuses a room
// that is not "inspected" — on the same blocked page VY-13 built, which names the room. ⚠️ Everywhere else nothing changes: a room that
// is merely not cleaned yet stays the desk's call (VY-13's ruling).

uses(DatabaseTransactions::class);

function vy27Checkin(array $s, Reservation $reservation)
{
    return test()->actingAs(operatorUser($s, [], 'Front Desk'))
        ->post(route('app.front-desk.check-in', $reservation->id), ['date' => '2026-09-01', 'confirm_early' => 1]);
}

function vy27Inspection(array $s, bool $on): void
{
    PropertyPolicy::query()->updateOrCreate(['property_id' => $s['property']->id], ['inspection_by_second_person' => $on]);
}

it('⚠️⚠️ with inspection by a second person ON, a room marked only "clean" is not checked into — the page names the room', function () {
    $s = seedScenario(1);
    vy27Inspection($s, true);
    $s['units'][0]->forceFill(['housekeeping_status' => 'clean', 'name' => 'Garden 4'])->save();
    $reservation = book($s, ['unit_id' => $s['units'][0]->id]);

    vy27Checkin($s, $reservation)->assertOk()
        ->assertSee(__('operator/check-in-blocked.heading'))
        ->assertSee(__('operator/check-in-blocked.not_inspected', ['room' => 'Garden 4']));
    expect($reservation->refresh()->status)->toBe('confirmed');

    // the guard is in the action: a caller with no screen is refused too
    expect(fn () => app(CheckInReservation::class)->handle($reservation))->toThrow(RoomNotReadyException::class);

    // once inspected, the same stay checks in
    $s['units'][0]->forceFill(['housekeeping_status' => 'inspected'])->save();
    vy27Checkin($s, $reservation)->assertRedirect();
    expect($reservation->refresh()->status)->toBe('checked_in');
});

it('CONTROL — with the setting OFF, a room that is only "clean" (or even dirty) checks in exactly as before (VY-13)', function () {
    $s = seedScenario(2);
    vy27Inspection($s, false);
    $s['units'][0]->forceFill(['housekeeping_status' => 'clean'])->save();
    $s['units'][1]->forceFill(['housekeeping_status' => 'dirty'])->save();
    $clean = book($s, ['unit_id' => $s['units'][0]->id]);
    $dirty = book($s, ['unit_id' => $s['units'][1]->id]);

    vy27Checkin($s, $clean)->assertRedirect();
    vy27Checkin($s, $dirty)->assertRedirect();
    expect($clean->refresh()->status)->toBe('checked_in')->and($dirty->refresh()->status)->toBe('checked_in');
});
