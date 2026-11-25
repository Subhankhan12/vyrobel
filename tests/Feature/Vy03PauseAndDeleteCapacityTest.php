<?php

declare(strict_types=1);

use App\Exceptions\Booking\InventoryOversoldException;
use App\Models\Unit;
use App\Services\AvailabilityService;
use App\Services\OwnerUnitStatusService;
use App\Support\Inventory\RoomCapacity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

// ⚠️⚠️ D-VY03-NOT-EXAMINED (VY-03 covered a block and "out of order"; examined and closed 2026-11-25) — PAUSING OR DELETING A UNIT MAY NOT
// LEAVE MORE BOOKINGS THAN ROOMS.
//
// A booking with NO room assigned yet sits on no unit: it counts against the room type's capacity. Pausing an EMPTY unit (or deleting one
// — a unit with any stay cannot be deleted at all) took a room those bookings relied on, and the stored figure clamped to a quiet 0.
// Both are refused now, with the figures, and nothing is written. ⚠️ What is NOT refused, on purpose: pausing a unit that has its OWN
// stays — they keep their room, and whether that should be refused is the founder's open question, untouched here.
//
// The world: two rooms; on 1–3 Sep one stay seated on room A and one with no room yet — both rooms are needed.

uses(DatabaseTransactions::class);

function vy03pWorld(): array
{
    $s = seedScenario(2);
    [$a, $b] = $s['units'];
    $a->forceFill(['code' => 'ROOM-A'])->save();
    $b->forceFill(['code' => 'ROOM-B'])->save();
    book($s, ['unit_id' => $a->id]);   // seated on A
    book($s);                          // no room yet

    return [$s, $a, $b];
}

function vy03pActive(Unit $unit): bool
{
    return (bool) DB::table('units')->where('id', $unit->id)->value('is_active');
}

it('⚠️⚠️ pausing the EMPTY room the unassigned booking relies on is refused — with the figures — and nothing is paused', function () {
    [$s, $a, $b] = vy03pWorld();
    $manager = operatorUser($s, [], 'Hotel Manager');

    $this->actingAs($manager)->post(route('app.inventory.units.active', $b->id), ['active' => 0])
        ->assertRedirect()->assertSessionHas('units_error', trans_choice('php/http/controllers/operator/inventory_action_controller.unit_pause_oversells', 2,
            ['code' => 'ROOM-B', 'count' => 2, 'date' => CarbonImmutable::parse('2026-09-01')->translatedFormat('j M Y')]));
    expect(vy03pActive($b))->toBeTrue();

    // the guard is in the SERVICE, so the owner's pause and any caller with no screen are refused too
    expect(fn () => app(OwnerUnitStatusService::class)->pause($b->fresh()))->toThrow(InventoryOversoldException::class);
    expect(vy03pActive($b))->toBeTrue();
});

it('⚠️ pausing the room that carries its OWN stay is allowed — the stay keeps its room, the unassigned one still has room B', function () {
    [$s, $a, $b] = vy03pWorld();

    expect(RoomCapacity::ifPaused((string) $a->room_type_id, (string) $a->id, '2026-08-01', null)['nights'])->toBe(0);
    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.inventory.units.active', $a->id), ['active' => 0])
        ->assertRedirect()->assertSessionHas('units_notice');
    expect(vy03pActive($a))->toBeFalse();
});

it('⚠️⚠️ deleting the EMPTY room is refused the same way — it has no history of its own, but the unassigned booking needs it', function () {
    [$s, $a, $b] = vy03pWorld();

    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->delete(route('app.inventory.units.destroy', $b->id))
        ->assertRedirect()->assertSessionHas('units_error', trans_choice('php/http/controllers/operator/inventory_action_controller.unit_delete_oversells', 2,
            ['code' => 'ROOM-B', 'count' => 2, 'date' => CarbonImmutable::parse('2026-09-01')->translatedFormat('j M Y')]));
    expect(Unit::query()->whereKey($b->id)->exists())->toBeTrue();
});

it('a bulk pause that would leave too few rooms pauses NONE of the selection, and names the unit that tips it over', function () {
    [$s, $a, $b] = vy03pWorld();
    $extra = Unit::create(['property_id' => $s['property']->id, 'room_type_id' => $s['roomType']->id, 'code' => 'ROOM-C']);
    app(AvailabilityService::class)->recompute($s['roomType']->id, '2026-09-01', '2026-09-10');

    // the units are taken in their own order (B before C): B alone is fine (three rooms, two bookings); C after it would leave one
    // room for two bookings — so C is the one named, and B, already paused inside the transaction, is rolled back with it
    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.inventory.units.bulk-active'), ['unit_ids' => [$extra->id, $b->id], 'active' => 0])
        ->assertRedirect()->assertSessionHas('units_error');
    expect(session('units_error'))->toContain('ROOM-C');
    expect(vy03pActive($extra))->toBeTrue()->and(vy03pActive($b))->toBeTrue();   // ALL OR NOTHING
});

it('CONTROL — with no unassigned booking, the empty room pauses and deletes as before', function () {
    $s = seedScenario(2);
    [$a, $b] = $s['units'];
    book($s, ['unit_id' => $a->id]);
    $manager = operatorUser($s, [], 'Hotel Manager');

    $this->actingAs($manager)->post(route('app.inventory.units.active', $b->id), ['active' => 0])->assertSessionHas('units_notice');
    expect(vy03pActive($b))->toBeFalse();
    $this->actingAs($manager)->delete(route('app.inventory.units.destroy', $b->id))->assertSessionHas('units_notice');
    expect(Unit::query()->whereKey($b->id)->exists())->toBeFalse();
});
