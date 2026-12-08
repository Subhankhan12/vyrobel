<?php

declare(strict_types=1);

use App\Models\LeaveRequest;
use App\Models\Property;
use App\Support\Schedule\ShiftType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Lang;

uses(DatabaseTransactions::class);

// 2026-12-08 — the Schedule page's single add, move and leave refusals were five fixed English sentences (found while the bulk
// "Add shift" of his list was finished: briefs/LIST-2026-12-08.md, item 4). They are keys now (I18N-01): a German reader is
// refused in German. Each is read from the page's own flash, after the real POST.

function srwScenario(): array
{
    $org = newDemoOrg();
    $property = Property::create(['name' => 'Refusal House', 'type' => 'hotel', 'currency' => 'EUR', 'timezone' => 'UTC']);
    $s = ['org' => $org];
    $manager = operatorUser($s, ['name' => 'Rosa Manager', 'locale' => 'de'], 'Hotel Manager');
    $desk = operatorUser($s, ['name' => 'Frank Desk'], 'Front Desk');

    return compact('org', 'property', 'manager', 'desk');
}

/** The German sentence for a key — and proof the key HAS a German sentence (no silent fall back to English). */
function srwGerman(string $key, array $replace = []): string
{
    expect(Lang::hasForLocale($key, 'de'))->toBeTrue()
        ->and(trans($key, $replace, 'de'))->not->toBe(trans($key, $replace, 'en'));

    return trans($key, $replace, 'de');
}

it('⚠️ refuses a manager’s own time-off — approving it or granting it — in the reader’s language', function () {
    $s = srwScenario();
    $today = CarbonImmutable::now()->toDateString();

    $this->actingAs($s['manager'])->post(route('app.schedule.timeoff'), ['start_date' => $today, 'end_date' => $today])->assertRedirect();
    $own = LeaveRequest::query()->where('user_id', $s['manager']->id)->firstOrFail();

    $this->actingAs($s['manager'])->post(route('app.schedule.leave.approve', $own->id), ['week' => 0, 'dept' => 'all'])
        ->assertSessionHas('schedule_error', srwGerman('php/services/leave_service.cannot_approve_own'));
    $this->actingAs($s['manager'])->post(route('app.schedule.leave.grant'), ['user_id' => $s['manager']->id, 'start_date' => $today, 'end_date' => $today])
        ->assertSessionHas('schedule_error', srwGerman('php/services/leave_service.cannot_grant_own'));
});

it('⚠️ refuses a shift on approved leave, and a move from an empty day, in the reader’s language', function () {
    $s = srwScenario();
    $today = CarbonImmutable::now()->toDateString();
    $this->actingAs($s['manager'])->post(route('app.schedule.leave.grant'), ['user_id' => $s['desk']->id, 'start_date' => $today, 'end_date' => $today])
        ->assertSessionMissing('schedule_error');

    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['property']->id])
        ->post(route('app.schedule.assign'), ['user_id' => $s['desk']->id, 'date' => $today, 'shift_type' => ShiftType::LATE, 'week' => 0, 'dept' => 'all'])
        ->assertSessionHas('schedule_error', srwGerman('php/services/shift_roster_service.on_approved_leave', ['name' => 'Frank Desk']));

    $tomorrow = CarbonImmutable::now()->addDay()->toDateString();
    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['property']->id])
        ->post(route('app.schedule.move'), ['from_user' => $s['desk']->id, 'to_user' => $s['manager']->id, 'from_date' => $tomorrow, 'to_date' => $tomorrow, 'week' => 0, 'dept' => 'all'])
        ->assertSessionHas('schedule_error', srwGerman('php/services/shift_roster_service.no_shift_to_move'));
});
