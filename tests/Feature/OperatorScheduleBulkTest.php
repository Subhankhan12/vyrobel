<?php

use App\Exceptions\Schedule\ScheduleException;
use App\Exceptions\Schedule\ShiftBatchConflictException;
use App\Exceptions\Schedule\ShiftBatchTooLargeException;
use App\Models\AuditEvent;
use App\Models\LeaveRequest;
use App\Models\Property;
use App\Models\Shift;
use App\Models\User;
use App\Services\LeaveService;
use App\Services\ShiftRosterService;
use App\Support\Events\AuditEventRecorder;
use App\Support\Schedule\ShiftType;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;

uses(DatabaseTransactions::class);

// 2026-12-07 — THE FOUNDER'S MULTI-SELECT "Add shift": several team members × several days (picked one by one, or a
// continuous range) saved in ONE operation through ShiftRosterService::assignMany — composed from the single add, ALL OR
// NOTHING (a working shift never lands on approved leave; one conflict refuses the whole batch and names every pair),
// bounded (31 days, 200 shifts), manager-gated (schedule.manage), real roster staff only, on the SELECTED property.
// The test clock is Sat 1 Aug 2026, so week 0 is Mon 27 Jul – Sun 2 Aug and week 1 starts Mon 3 Aug.

/** An org with two properties + a manager (schedule.manage) + two staff in different teams + an owner (not staff). */
function bulkShiftScenario(): array
{
    $org = newDemoOrg();
    $propertyA = Property::create(['name' => 'Alpha House', 'type' => 'hotel', 'currency' => 'EUR', 'timezone' => 'UTC']);
    $propertyB = Property::create(['name' => 'Bravo House', 'type' => 'hotel', 'currency' => 'EUR', 'timezone' => 'UTC']);

    $s = ['org' => $org];
    $manager = operatorUser($s, ['name' => 'Rosa Manager'], 'Hotel Manager');
    $desk = operatorUser($s, ['name' => 'Frank Desk'], 'Front Desk');
    $house = operatorUser($s, ['name' => 'Hana Housekeeping'], 'Housekeeping');
    $owner = operatorUser($s, ['name' => 'Olivia Owner'], 'External Owner');

    return compact('org', 'propertyA', 'propertyB', 'manager', 'desk', 'house', 'owner');
}

/** POST the Add shift dialog as $actor, with $property selected (the dialog's own field names). */
function bulkShiftPost($test, User $actor, Property $property, array $fields): TestResponse
{
    return $test->actingAs($actor)->withSession(['current_property_id' => $property->id])
        ->post('/app/schedule/shifts', array_merge(['week' => 0, 'dept' => 'all', 'shift_type' => ShiftType::DAY, 'day_mode' => 'pick'], $fields));
}

/** Approved time off for $user (a fixture row, as the manager's approval leaves it). */
function bulkShiftLeave(array $s, User $user, string $from, string $to): void
{
    LeaveRequest::create([
        'user_id' => $user->id, 'start_date' => $from, 'end_date' => $to, 'reason' => 'Annual leave',
        'status' => 'approved', 'requested_by' => $user->id, 'reviewed_by' => $s['manager']->id,
    ]);
}

/** The shifts one staff member holds on a property, as "date type" strings in date order. */
function bulkShiftsOf(Property $property, User $user): array
{
    return Shift::where('property_id', $property->id)->where('user_id', $user->id)->orderBy('date')->get()
        ->map(fn (Shift $x): string => $x->date->toDateString().' '.$x->shift_type)->all();
}

// ── 1. SEVERAL MEMBERS × SEVERAL PICKED DAYS — every pair saved, in one save, on the selected property ─────────────
it('saves every chosen team member on every chosen day in one save', function () {
    $s = bulkShiftScenario();

    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id, $s['house']->id],
        'dates' => ['2026-07-28', '2026-07-30', '2026-08-01'],
        'shift_type' => ShiftType::LATE,
    ])->assertRedirect(route('app.schedule', ['week' => 0, 'dept' => 'all']))
        ->assertSessionHas('schedule_status', '6 shifts added.')
        ->assertSessionHas('schedule_status_more', []);

    $expected = ['2026-07-28 late', '2026-07-30 late', '2026-08-01 late'];
    expect(bulkShiftsOf($s['propertyB'], $s['desk']))->toBe($expected)
        ->and(bulkShiftsOf($s['propertyB'], $s['house']))->toBe($expected)
        ->and(Shift::where('property_id', $s['propertyA']->id)->count())->toBe(0);   // never the other property

    // Each shift is the single add's own write — one audit row per shift, stamped with the manager.
    $ids = Shift::where('property_id', $s['propertyB']->id)->pluck('id')->map(fn ($id) => (string) $id)->all();
    $audits = AuditEvent::where('action', 'schedule.shift.assigned')->whereIn('subject_id', $ids)->get();
    expect($audits)->toHaveCount(6)
        ->and($audits->pluck('actor_id')->unique()->values()->all())->toBe([(string) $s['manager']->id]);
});

// ── 2. A CONTINUOUS RANGE — every day from–to, read the right way round, landing on the week it fills ──────────────
it('saves a continuous date range and lands on the week the shifts are in', function () {
    $s = bulkShiftScenario();

    // Mon 3 – Sun 9 Aug is NEXT week: the manager posted from week 0, and lands on week 1 where the shifts are.
    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id], 'day_mode' => 'range', 'from' => '2026-08-03', 'to' => '2026-08-09',
        // The pick-list's fields ride along disabled in a browser; if one ever arrives, the range still wins.
        'dates' => ['2026-07-27'],
    ])->assertRedirect(route('app.schedule', ['week' => 1, 'dept' => 'all']))
        ->assertSessionHas('schedule_status', '7 shifts added.');

    expect(bulkShiftsOf($s['propertyB'], $s['desk']))->toBe([
        '2026-08-03 day', '2026-08-04 day', '2026-08-05 day', '2026-08-06 day', '2026-08-07 day', '2026-08-08 day', '2026-08-09 day',
    ]);

    // A range typed backwards is read the right way round (as time off is).
    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['house']->id], 'day_mode' => 'range', 'from' => '2026-07-29', 'to' => '2026-07-27', 'shift_type' => ShiftType::EARLY,
    ])->assertRedirect(route('app.schedule', ['week' => 0, 'dept' => 'all']))
        ->assertSessionHas('schedule_status', '3 shifts added.');
    expect(bulkShiftsOf($s['propertyB'], $s['house']))->toBe(['2026-07-27 early', '2026-07-28 early', '2026-07-29 early']);
});

// ── 3. ALL OR NOTHING — one pair on approved leave refuses the WHOLE batch, and every conflict is named ────────────
it('refuses the whole batch when any shift would land on approved leave, naming each one', function () {
    $s = bulkShiftScenario();
    bulkShiftLeave($s, $s['house'], '2026-07-30', '2026-07-31');

    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id, $s['house']->id],
        'dates' => ['2026-07-29', '2026-07-30', '2026-07-31'],
    ])->assertRedirect(route('app.schedule', ['week' => 0, 'dept' => 'all']))
        ->assertSessionHas('schedule_bulk_error', 'Nothing was saved — 2 shifts would land on approved leave:')
        ->assertSessionHas('schedule_bulk_conflicts', [
            'Hana Housekeeping is on approved leave on Thu 30 Jul.',
            'Hana Housekeeping is on approved leave on Fri 31 Jul.',
        ])
        ->assertSessionHasInput('day_mode', 'pick')   // the dialog re-opens with the choices as they were
        ->assertSessionMissing('schedule_status');

    // NOTHING written — not even Frank's three shifts, which had no conflict of their own.
    expect(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(0)
        ->and(AuditEvent::where('action', 'schedule.shift.assigned')->where('actor_id', $s['manager']->id)->count())->toBe(0);

    // The page shows the refusal inside the dialog, in words.
    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->followingRedirects()
        ->post('/app/schedule/shifts', ['week' => 0, 'dept' => 'all', 'shift_type' => 'day', 'day_mode' => 'pick',
            'user_ids' => [$s['house']->id], 'dates' => ['2026-07-30']])
        ->assertOk()
        ->assertSee('Nothing was saved — 1 shift would land on approved leave:')
        ->assertSee('Hana Housekeeping is on approved leave on Thu 30 Jul.');

    // Clearing ("Off") on a leave day is not a conflict — as for one cell.
    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['house']->id], 'dates' => ['2026-07-30', '2026-07-31'], 'shift_type' => ShiftType::OFF,
    ])->assertSessionHas('schedule_status', 'There were no shifts to clear on those days.')
        ->assertSessionMissing('schedule_bulk_error');
});

// ── 4. 🪤 REAL STAFF ONLY — a forged id (another org's staff, this org's owner) refuses the save ──────────────────
it('refuses a team member who is not on this organisation’s roster', function () {
    $s = bulkShiftScenario();
    $other = newDemoOrg();
    $foreign = operatorUser(['org' => $other], ['name' => 'Foreign Staff'], 'Hotel Manager');
    app(TenantContext::class)->set($s['org']->id);

    foreach ([$foreign, $s['owner']] as $forged) {
        bulkShiftPost($this, $s['manager'], $s['propertyB'], [
            'user_ids' => [$s['desk']->id, $forged->id], 'dates' => ['2026-07-28'],
        ])->assertRedirect(route('app.schedule', ['week' => 0, 'dept' => 'all']))
            ->assertSessionHasErrors(['user_ids.1' => 'Someone you chose is not on this team’s roster — choose the team members again.'])
            ->assertSessionHasInput('day_mode', 'pick');
    }

    expect(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(0)       // not even the real one
        ->and(Shift::withoutGlobalScopes()->where('user_id', $foreign->id)->count())->toBe(0);

    // The refusal shows inside the re-opened dialog, back on the week it was opened on (no Referer needed).
    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->followingRedirects()
        ->post('/app/schedule/shifts', ['week' => 0, 'dept' => 'all', 'shift_type' => 'day', 'day_mode' => 'pick',
            'user_ids' => [$s['owner']->id], 'dates' => ['2026-07-28']])
        ->assertOk()
        ->assertSee('Someone you chose is not on this team’s roster — choose the team members again.');
});

// ── 5. 🔒 PERMISSION + READ-ONLY — manager-only (schedule.manage); a paused workspace writes nothing ─────────────
it('is manager-only and refused while the workspace is read-only', function () {
    $s = bulkShiftScenario();
    $fields = ['user_ids' => [$s['desk']->id, $s['house']->id], 'dates' => ['2026-07-28', '2026-07-29']];

    bulkShiftPost($this, $s['desk'], $s['propertyB'], $fields)->assertForbidden();        // Front Desk: schedule.view only
    bulkShiftPost($this, $s['house'], $s['propertyB'], $fields)->assertForbidden();
    expect(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(0);

    $this->app['auth']->forgetGuards();
    $this->post('/app/schedule/shifts', $fields + ['day_mode' => 'pick', 'shift_type' => 'day'])->assertRedirect();   // a guest → sign in
    expect(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(0);

    $s['org']->update(['paused_until' => CarbonImmutable::now()->addDays(5)]);
    bulkShiftPost($this, $s['manager'], $s['propertyB'], $fields)->assertRedirect()->assertSessionHas('schedule_error');
    expect(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(0);
});

// ── 6. 🔒 ISOLATION — the SELECTED property (never a posted one) and the manager's OWN organisation only ──────────
it('writes only to the selected property and the manager’s own organisation', function () {
    $s = bulkShiftScenario();

    // A posted property_id is ignored: Bravo is selected, so Bravo is written.
    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id], 'dates' => ['2026-07-28'], 'property_id' => $s['propertyA']->id,
    ])->assertSessionHas('schedule_status', '1 shift added.');
    expect(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(1)
        ->and(Shift::where('property_id', $s['propertyA']->id)->count())->toBe(0);

    // Alpha selected → Alpha written; Bravo's shift untouched.
    bulkShiftPost($this, $s['manager'], $s['propertyA'], [
        'user_ids' => [$s['desk']->id], 'dates' => ['2026-07-28'], 'shift_type' => ShiftType::EARLY,
    ])->assertSessionHas('schedule_status', '1 shift added.');
    expect(bulkShiftsOf($s['propertyA'], $s['desk']))->toBe(['2026-07-28 early'])
        ->and(bulkShiftsOf($s['propertyB'], $s['desk']))->toBe(['2026-07-28 day']);

    // Another organisation's manager can't roster this org's people (they are not on THEIR roster), and sees none of it.
    $other = newDemoOrg();
    $otherProperty = Property::create(['name' => 'Other House', 'type' => 'hotel', 'currency' => 'EUR', 'timezone' => 'UTC']);
    $otherManager = operatorUser(['org' => $other], ['name' => 'Otto Manager'], 'Hotel Manager');

    bulkShiftPost($this, $otherManager, $otherProperty, [
        'user_ids' => [$s['desk']->id], 'dates' => ['2026-07-29'],
    ])->assertSessionHasErrors('user_ids.0');
    expect(Shift::withoutGlobalScopes()->where('user_id', $s['desk']->id)->count())->toBe(2);   // still only the two above

    $this->actingAs($otherManager)->withSession(['current_property_id' => $otherProperty->id])
        ->get('/app/schedule')->assertOk()->assertDontSee('Frank Desk')->assertDontSee('data-shift-type="early"', false);
});

// ── 7. THE GRID SHOWS WHAT WAS SAVED — the week view and its team filter, with the count in words ─────────────────
it('shows the new shifts on the grid, filters included, with how many were added', function () {
    $s = bulkShiftScenario();

    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->followingRedirects()
        ->post('/app/schedule/shifts', ['week' => 0, 'dept' => 'all', 'shift_type' => ShiftType::EARLY, 'day_mode' => 'pick',
            'user_ids' => [$s['desk']->id, $s['house']->id], 'dates' => ['2026-07-27', '2026-07-31', '2026-08-02']])
        ->assertOk()
        ->assertSee('6 shifts added.');

    $page = fn (string $query) => $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->get('/app/schedule'.$query)->assertOk()->getContent();

    expect(substr_count($page('?week=0&dept=all'), 'data-shift-type="early"'))->toBe(6)
        ->and(substr_count($page('?week=0&dept=frontdesk'), 'data-shift-type="early"'))->toBe(3)
        ->and(substr_count($page('?week=0&dept=housekeeping'), 'data-shift-type="early"'))->toBe(3)
        ->and(substr_count($page('?week=1&dept=all'), 'data-shift-type="early"'))->toBe(0);

    // The dialog offers exactly the grid's people (the owner is not staff) — and its two checklists post as arrays.
    $html = $page('?week=0&dept=all');
    expect($html)->toContain('action="'.route('app.schedule.assign.bulk').'"')   // ONE save for the whole selection
        ->and($html)->toContain('name="user_ids[]"')
        ->and($html)->toContain('name="dates[]"')
        ->and($html)->toContain('value="'.$s['house']->id.'"')
        ->and($html)->not->toContain('value="'.$s['owner']->id.'"')
        ->and($html)->toContain('value="2026-08-23"')       // the 4th week offered one by one…
        ->and($html)->not->toContain('value="2026-08-24"'); // …and no further (a longer stretch is the range)
});

// ── 8. EXISTING SHIFTS — replaced like the single add, and the message says what changed; Off clears ─────────────
it('replaces existing shifts like the single add and says what changed', function () {
    $s = bulkShiftScenario();
    $roster = app(ShiftRosterService::class);
    $this->actingAs($s['manager']);
    $roster->assign($s['propertyB'], $s['desk'], CarbonImmutable::parse('2026-07-28'), ShiftType::DAY);
    $roster->assign($s['propertyB'], $s['desk'], CarbonImmutable::parse('2026-07-29'), ShiftType::LATE);
    $roster->assign($s['propertyB'], $s['desk'], CarbonImmutable::parse('2026-07-30'), ShiftType::LATE);

    // ⚠️ ONE changed and TWO already set, never one of each: with equal counts a swap of "changed" and "already set"
    //    prints the same two lines, and SCHED-BULK-M6 stayed green (2026-12-07, the release's mutation run).
    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id], 'dates' => ['2026-07-28', '2026-07-29', '2026-07-30', '2026-07-31'], 'shift_type' => ShiftType::LATE,
    ])->assertSessionHas('schedule_status', '1 shift added.')
        ->assertSessionHas('schedule_status_more', ['1 existing shift changed.', '2 shifts were already set that way.']);
    expect(bulkShiftsOf($s['propertyB'], $s['desk']))->toBe(['2026-07-28 late', '2026-07-29 late', '2026-07-30 late', '2026-07-31 late']);

    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id], 'day_mode' => 'range', 'from' => '2026-07-27', 'to' => '2026-07-29', 'shift_type' => ShiftType::OFF,
    ])->assertSessionHas('schedule_status', '2 shifts cleared.');
    expect(bulkShiftsOf($s['propertyB'], $s['desk']))->toBe(['2026-07-30 late', '2026-07-31 late']);
});

// ── 9. BOUNDED — 31 days and 200 shifts at most, checked on the server ───────────────────────────────────────────
it('refuses a batch over the bounds and writes nothing', function () {
    $s = bulkShiftScenario();
    $tooManyDays = 'One save can cover at most 31 days — choose fewer days.';

    // A 32-day range.
    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id], 'day_mode' => 'range', 'from' => '2026-08-01', 'to' => '2026-09-01', 'week' => 2,
    ])->assertRedirect(route('app.schedule', ['week' => 2, 'dept' => 'all']))
        ->assertSessionHasErrors(['to' => $tooManyDays]);

    // 32 picked days.
    $dates = [];
    for ($d = CarbonImmutable::parse('2026-08-01'); count($dates) < 32; $d = $d->addDay()) {
        $dates[] = $d->toDateString();
    }
    bulkShiftPost($this, $s['manager'], $s['propertyB'], ['user_ids' => [$s['desk']->id], 'dates' => $dates])
        ->assertSessionHasErrors(['dates' => $tooManyDays]);

    // 7 people × 31 days = 217 shifts, over 200.
    $people = [$s['desk']->id, $s['house']->id, $s['manager']->id];
    for ($i = 0; $i < 4; $i++) {
        $people[] = operatorUser($s, ['name' => 'Extra Staff '.$i], 'Housekeeping')->id;
    }
    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => $people, 'day_mode' => 'range', 'from' => '2026-08-01', 'to' => '2026-08-31',
    ])->assertSessionHas('schedule_bulk_error', 'One save can hold at most 200 shifts — choose fewer people or days.');

    expect(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(0);

    // The range error shows inside the re-opened dialog.
    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->followingRedirects()
        ->post('/app/schedule/shifts', ['week' => 0, 'dept' => 'all', 'shift_type' => 'day', 'day_mode' => 'range',
            'user_ids' => [$s['desk']->id], 'from' => '2026-08-01', 'to' => '2026-09-01'])
        ->assertOk()
        ->assertSee($tooManyDays);
});

// ── 10. THE SINGLE ADD STILL WORKS, unchanged ─────────────────────────────────────────────────────────────────────
it('keeps the single-shift add working', function () {
    $s = bulkShiftScenario();

    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->post('/app/schedule/shift', ['user_id' => $s['desk']->id, 'date' => '2026-07-28', 'shift_type' => ShiftType::EARLY, 'week' => 0, 'dept' => 'all'])
        ->assertRedirect(route('app.schedule', ['week' => 0, 'dept' => 'all']))
        ->assertSessionHas('schedule_status', 'Shift updated.');
    expect(bulkShiftsOf($s['propertyB'], $s['desk']))->toBe(['2026-07-28 early']);
});

// ── 11. THE SERVICE ITSELF — dedupe, bounds, conflicts listed, all-or-nothing even on a mid-batch refusal ────────
it('bounds, dedupes and refuses as a unit in the service, even mid-batch', function () {
    $s = bulkShiftScenario();
    $this->actingAs($s['manager']);
    $roster = app(ShiftRosterService::class);
    $day = fn (string $d) => CarbonImmutable::parse($d);

    // Duplicate people and days count once.
    $result = $roster->assignMany($s['propertyB'], [$s['desk'], $s['desk']], [$day('2026-07-28'), $day('2026-07-28'), $day('2026-07-27')], ShiftType::DAY);
    expect($result->added)->toBe(2)->and($result->dates)->toBe(['2026-07-27', '2026-07-28']);

    // Over the bound → refused before any write.
    $dates = [];
    for ($i = 0; $i <= ShiftRosterService::MAX_DAYS; $i++) {
        $dates[] = $day('2026-08-03')->addDays($i);
    }
    expect(fn () => $roster->assignMany($s['propertyB'], [$s['house']], $dates, ShiftType::DAY))->toThrow(ShiftBatchTooLargeException::class);

    // Conflicts: every pair named.
    bulkShiftLeave($s, $s['house'], '2026-08-04', '2026-08-05');
    try {
        $roster->assignMany($s['propertyB'], [$s['desk'], $s['house']], [$day('2026-08-04'), $day('2026-08-05'), $day('2026-08-06')], ShiftType::LATE);
        $this->fail('The batch should have been refused.');
    } catch (ShiftBatchConflictException $e) {
        expect(array_map(fn (array $c): string => $c['name'].' '.$c['date'], $e->conflicts))
            ->toBe(['Hana Housekeeping 2026-08-04', 'Hana Housekeeping 2026-08-05']);
    }
    expect(bulkShiftsOf($s['propertyB'], $s['house']))->toBe([])
        ->and(bulkShiftsOf($s['propertyB'], $s['desk']))->toBe(['2026-07-27 day', '2026-07-28 day']);

    // Leave approved BETWEEN the check and the writes: assign() refuses the 3rd write, and the ONE transaction takes the
    // first two back with it. (The leave answer is scripted: the 4 pre-checks say no, then the 7th question — the 3rd
    // write's own check — says yes.)
    $asked = 0;
    $leave = Mockery::mock(LeaveService::class)->makePartial();
    $leave->shouldReceive('isOnApprovedLeave')->andReturnUsing(function () use (&$asked): bool {
        return ++$asked === 7;
    });
    $racing = new ShiftRosterService(app(AuditEventRecorder::class), $leave);

    expect(fn () => $racing->assignMany($s['propertyA'], [$s['desk'], $s['house']], [$day('2026-08-10'), $day('2026-08-11')], ShiftType::DAY))
        ->toThrow(ScheduleException::class);
    expect($asked)->toBe(7)
        ->and(Shift::where('property_id', $s['propertyA']->id)->count())->toBe(0);
});

// ── 12. A CLICK ON A CHECKLIST OPTION REACHES THE SELECT ENGINE ──────────────────────────────────────────────────────
// ⚠️ 2026-12-07 (found in review, before any browser): the shared select engine puts its open list INSIDE the closest
//    [role="dialog"] (so the focus trap sees it) and, for a list with a search box, picks an option in a click listener on
//    the DOCUMENT. A `@click.stop` on the dialog element therefore swallowed every mouse click on "Team members" and "Days"
//    options — the keyboard still worked, so a keyboard-only check passed. The backdrop closes on `@click.self`, so the
//    dialog needs no click stop at all.
it('lets a click inside the dialog reach the document, where the select engine picks an option', function () {
    $s = bulkShiftScenario();

    $html = $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyA']->id])
        ->get('/app/schedule?week=0&dept=all')->assertOk()->getContent();

    expect(preg_match('~<div\b[^>]*\brole="dialog"[^>]*\baria-labelledby="vy-dlg-schedule-shift-t"[^>]*>~', $html, $tag))->toBe(1);
    expect($tag[0])->not->toMatch('~(@|x-on:)click\.stop~');
    // the select engine's fields really are inside it (the reason the stop mattered)
    expect($html)->toContain('name="user_ids[]"');
});

// ── 13. A LEAVE CLASH FOUND MID-BATCH IS WORDED LIKE THE REST (D-SCHEDULE-BULK-NITS a, 2026-12-08) ────────────────────
// ⚠️ Leave approved BETWEEN the batch's own check and the writes is refused by assign() itself. That refusal reached the
//    dialog as assign()'s single-add sentence ("… is on approved leave that day — clear the leave first."), in English in
//    every language (that sentence is keyed too since 2026-12-08). It is now the batch's own refusal: who and which day, in the same keyed sentences as the pre-check's.
it('words a leave clash found mid-batch through the same keys as the batch check, and saves nothing', function () {
    $s = bulkShiftScenario();

    // The leave answer is scripted per pair: Frank on Tue 11 Aug is free when the batch checks every pair, and on approved
    // leave when his own write asks again (approved in between). Every other answer is "free".
    $asks = [];
    $leave = Mockery::mock(LeaveService::class)->makePartial();
    $leave->shouldReceive('isOnApprovedLeave')->andReturnUsing(function (string $userId, string $date) use (&$asks, $s): bool {
        $pair = $userId.'|'.$date;
        $asks[$pair] = ($asks[$pair] ?? 0) + 1;

        return $pair === $s['desk']->id.'|2026-08-11' && $asks[$pair] === 2;
    });
    $this->app->instance(LeaveService::class, $leave);

    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id, $s['house']->id], 'dates' => ['2026-08-10', '2026-08-11', '2026-08-12'], 'week' => 2,
    ])->assertRedirect(route('app.schedule', ['week' => 2, 'dept' => 'all']))
        ->assertSessionHas('schedule_bulk_error', 'Nothing was saved — 1 shift would land on approved leave:')
        ->assertSessionHas('schedule_bulk_conflicts', ['Frank Desk is on approved leave on Tue 11 Aug.'])
        ->assertSessionHasInput('day_mode', 'pick')
        ->assertSessionMissing('schedule_status');

    expect($asks[$s['desk']->id.'|2026-08-11'])->toBe(2)   // the write's own check is what refused…
        // …after Frank's and Hana's Monday shifts were written, and the transaction took both back
        ->and(Shift::where('property_id', $s['propertyB']->id)->count())->toBe(0)
        ->and(AuditEvent::where('action', 'schedule.shift.assigned')->where('actor_id', $s['manager']->id)->count())->toBe(0);
});

// ── 14. A SHIFT THAT IS ALREADY SET WRITES NO AUDIT ROW (D-SCHEDULE-BULK-NITS b, 2026-12-08) ─────────────────────────────
// ⚠️ Counts kept UNEQUAL (2 added, 1 changed, 2 already set) so a swap of any two is seen (SCHED-BULK-M6's lesson).
it('writes an audit row for each real change only, never for a shift already set that way', function () {
    $s = bulkShiftScenario();
    $roster = app(ShiftRosterService::class);
    $this->actingAs($s['manager']);
    $changed = $roster->assign($s['propertyB'], $s['desk'], CarbonImmutable::parse('2026-07-28'), ShiftType::DAY);
    $same1 = $roster->assign($s['propertyB'], $s['desk'], CarbonImmutable::parse('2026-07-29'), ShiftType::LATE);
    $same2 = $roster->assign($s['propertyB'], $s['desk'], CarbonImmutable::parse('2026-07-30'), ShiftType::LATE);
    $auditsOf = fn (?Shift $shift): int => AuditEvent::where('action', 'schedule.shift.assigned')->where('subject_id', (string) $shift?->id)->count();
    $before = AuditEvent::where('action', 'schedule.shift.assigned')->count();

    bulkShiftPost($this, $s['manager'], $s['propertyB'], [
        'user_ids' => [$s['desk']->id], 'dates' => ['2026-07-28', '2026-07-29', '2026-07-30', '2026-07-31', '2026-08-01'], 'shift_type' => ShiftType::LATE,
    ])->assertSessionHas('schedule_status', '2 shifts added.')
        ->assertSessionHas('schedule_status_more', ['1 existing shift changed.', '2 shifts were already set that way.']);

    $added = Shift::where('property_id', $s['propertyB']->id)->whereIn('date', ['2026-07-31', '2026-08-01'])->get();
    expect(AuditEvent::where('action', 'schedule.shift.assigned')->count() - $before)->toBe(3)   // 2 added + 1 changed
        ->and($auditsOf($changed))->toBe(2)                     // its first add, then the change
        ->and($auditsOf($same1))->toBe(1)->and($auditsOf($same2))->toBe(1)   // their first add only
        ->and($added->map(fn (Shift $x): int => $auditsOf($x))->all())->toBe([1, 1]);

    // The single add is the same path: the same type again writes nothing; a different type is one row.
    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->post('/app/schedule/shift', ['user_id' => $s['desk']->id, 'date' => '2026-07-29', 'shift_type' => ShiftType::LATE, 'week' => 0, 'dept' => 'all'])
        ->assertSessionHas('schedule_status', 'Shift updated.');
    expect($auditsOf($same1))->toBe(1);
    $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->post('/app/schedule/shift', ['user_id' => $s['desk']->id, 'date' => '2026-07-29', 'shift_type' => ShiftType::EARLY, 'week' => 0, 'dept' => 'all']);
    expect(AuditEvent::where('action', 'schedule.shift.assigned')->where('subject_id', (string) $same1?->id)->get()
        ->map(fn (AuditEvent $a): array => [$a->before, $a->after])->sortBy(fn (array $row): string => json_encode($row))->values()->all())
        ->toBe([
            [null, ['shift_type' => ShiftType::LATE]],                                   // its first add
            [['shift_type' => ShiftType::LATE], ['shift_type' => ShiftType::EARLY]],     // the one real change
        ]);
});

// ── 15. THE LIVE "N shifts will be saved" LINE CARRIES EACH PLURAL FORM ONCE (D-SCHEDULE-BULK-NITS c, 2026-12-08) ────────
// ⚠️ It carried one finished sentence per possible total — 0 … 200, twice (save and clear): 402 trans_choice() calls on every
//    render for a manager, and every one of them in the page (12 KB in English, ~50 KB in Russian or Arabic). It now carries
//    each form once with the index of the form for every total; the script fills in :count. PluralTableTest proves the
//    sentence a total reads as is exactly trans_choice()'s.
it('sends the dialog each plural form once, not a sentence for every possible total', function () {
    $s = bulkShiftScenario();

    $html = $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->get('/app/schedule?week=0&dept=all')->assertOk()->getContent();

    expect(substr_count($html, 'will be saved'))->toBe(2)            // ":count shift will be saved." and ":count shifts will be saved."
        ->and(substr_count($html, 'will be cleared'))->toBe(2)
        ->and($html)->not->toContain('200 shifts will be saved')
        ->and($html)->toContain(':count shifts will be saved.');
});

// ── 16. ONLY THE CURRENT REFUSAL SHOWS (D-SCHEDULE-BULK-NITS d, 2026-12-08) ───────────────────────────────────────────────
// ⚠️ After a refused save the dialog re-opens with the server's reason. Choosing more people or days until the live line
//    says the save is over the limit left the earlier leave refusal shown beside it — two refusals, only one current. The
//    server's box now hides while the dialog's own over-limit refusal is the current one.
it('hides the earlier refusal while the dialog’s own over-limit message is the current one', function () {
    $s = bulkShiftScenario();
    bulkShiftLeave($s, $s['house'], '2026-07-30', '2026-07-30');

    $html = $this->actingAs($s['manager'])->withSession(['current_property_id' => $s['propertyB']->id])
        ->followingRedirects()
        ->post('/app/schedule/shifts', ['week' => 0, 'dept' => 'all', 'shift_type' => 'day', 'day_mode' => 'pick',
            'user_ids' => [$s['house']->id], 'dates' => ['2026-07-30']])
        ->assertOk()
        ->assertSee('Hana Housekeeping is on approved leave on Thu 30 Jul.')
        ->getContent();

    expect(preg_match('~<div\b[^>]*\bclass="vy-sch-dlg-error"[^>]*>~', $html, $box))->toBe(1)
        ->and($box[0])->toContain('x-show="! overLimit()"')
        // the live line is the one that says "over the limit" — the same overLimit() decides both
        ->and($html)->toContain(':class="overLimit() ? \'is-over\' : \'\'"');
});
