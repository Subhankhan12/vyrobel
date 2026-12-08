<?php

use App\Models\ChannelMapping;
use App\Models\OverbookingConflict;
use App\Models\Plan;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\SyncJob;
use App\Models\Unit;
use App\Services\AssignmentService;
use App\Services\AvailabilityService;
use App\Services\BillingService;
use App\Services\OwnerUnitStatusService;
use App\Services\PropertyBookingPauseService;
use Carbon\CarbonImmutable;

// VY-19 (Release 2 · C) — the four channel gaps the audit found: a rescheduled stay pushed no availability; pausing a unit or a
// property wrote no event the push listener hears; an imported booking told nobody; an overbooking conflict was stored and shown
// nowhere. Real commits (the dispatcher is afterCommit), cleaned after — like AriPushTest.

beforeEach(fn () => flushQueue());
afterEach(fn () => cleanupCommittedTenantData());

/** channelScenario() with the room type mapped (and the rate plan), `$units` units, availability for 1–10 Sep. */
function vy19Mapped(int $units = 1): array
{
    $ctx = channelScenario();
    for ($i = 2; $i <= $units; $i++) {
        Unit::create(['property_id' => $ctx['scenario']['property']->id, 'room_type_id' => $ctx['scenario']['roomType']->id, 'code' => 'U'.$i]);
    }
    app(AvailabilityService::class)->recompute($ctx['scenario']['roomType']->id, '2026-09-01', '2026-09-10');
    ChannelMapping::factory()->roomType($ctx['scenario']['roomType'])->create(['channel_id' => $ctx['channel']->id, 'external_id' => 'chx-rt-1']);
    ChannelMapping::factory()->ratePlan($ctx['scenario']['ratePlan'])->create(['channel_id' => $ctx['channel']->id, 'external_id' => 'chx-rp-1']);

    return $ctx;
}

/** @return array<string, mixed> the newest ARI push job's payload */
function vy19LastPush(string $channelId): array
{
    return SyncJob::query()->where('channel_id', $channelId)->where('type', 'ari_push')->latest('created_at')->latest('id')->firstOrFail()->payload_summary;
}

it('pushes availability when a stay is rescheduled — the old nights and the new ones, in one range', function () {
    ['scenario' => $s, 'channel' => $channel] = vy19Mapped(units: 1);
    $reservation = book($s, ['unit_id' => $s['units'][0]->id]);
    $before = SyncJob::query()->where('channel_id', $channel->id)->where('type', 'ari_push')->count();

    app(AssignmentService::class)->reschedule($reservation->reservationUnits()->firstOrFail(), '2026-09-05', '2026-09-07');

    expect(SyncJob::query()->where('channel_id', $channel->id)->where('type', 'ari_push')->count())->toBe($before + 1)
        ->and(vy19LastPush($channel->id))->toMatchArray(['room_type_id' => $s['roomType']->id, 'start_date' => '2026-09-01', 'end_date' => '2026-09-07']);
});

it('pushes when a unit is paused or resumed, for its room type and the bookable window', function () {
    ['scenario' => $s, 'channel' => $channel] = vy19Mapped(units: 2);

    app(OwnerUnitStatusService::class)->pause($s['units'][0]->fresh());   // as loaded from the database (is_active set)
    expect(vy19LastPush($channel->id))->toMatchArray(['room_type_id' => $s['roomType']->id, 'start_date' => CarbonImmutable::today()->toDateString()]);
    $afterPause = SyncJob::query()->where('channel_id', $channel->id)->where('type', 'ari_push')->count();

    app(OwnerUnitStatusService::class)->resume($s['units'][0]->fresh());
    expect(SyncJob::query()->where('channel_id', $channel->id)->where('type', 'ari_push')->count())->toBe($afterPause + 1);
});

it('pushes every room type when a property stops or resumes taking bookings', function () {
    ['scenario' => $s, 'channel' => $channel] = vy19Mapped();

    app(PropertyBookingPauseService::class)->pause($s['property']);
    expect(vy19LastPush($channel->id))->toMatchArray(['room_type_id' => $s['roomType']->id, 'start_date' => CarbonImmutable::today()->toDateString()]);
    $afterPause = SyncJob::query()->where('channel_id', $channel->id)->where('type', 'ari_push')->count();

    app(PropertyBookingPauseService::class)->resume($s['property']->fresh());
    expect(SyncJob::query()->where('channel_id', $channel->id)->where('type', 'ari_push')->count())->toBe($afterPause + 1);
});

it('folds a burst of changes into the push that has not run yet — one call to Channex, covering all of them', function () {
    config(['queue.default' => 'database']);
    ['scenario' => $s, 'channel' => $channel] = vy19Mapped(units: 1);

    $reservation = book($s, ['unit_id' => $s['units'][0]->id]);                         // push queued, not run
    app(AssignmentService::class)->reschedule($reservation->reservationUnits()->firstOrFail(), '2026-09-05', '2026-09-07');

    expect(SyncJob::query()->where('channel_id', $channel->id)->where('type', 'ari_push')->count())->toBe(1)
        ->and(vy19LastPush($channel->id))->toMatchArray(['start_date' => '2026-09-01', 'end_date' => '2026-09-07']);

    drainSync();
    expect(fakeChannex()->pushCount())->toBe(1);
    $sent = collect(fakeChannex()->pushesFor($s['roomType']->id)[0]['snapshot']->dates)->pluck('available', 'date');
    expect($sent['2026-09-01'])->toBe(1)      // freed by the reschedule — read when the push ran
        ->and($sent['2026-09-05'])->toBe(0);  // taken by it
});

it('tells the staff about an overbooked channel booking, shows it, and seats it in a unit freed later', function () {
    config(['queue.default' => 'database']);
    ['scenario' => $s, 'channel' => $channel] = vy19Mapped(units: 1);
    app(BillingService::class)->ensurePlans();
    Subscription::create(['organization_id' => $s['org']->id, 'plan_id' => Plan::query()->where('code', 'pro_monthly')->firstOrFail()->id, 'status' => 'active']);
    $staff = operatorUser($s, [], 'Hotel Manager');
    book($s, ['unit_id' => $s['units'][0]->id]);    // the only unit is taken

    postChannexWebhook($channel, channexBookingPayload(['ota_name' => 'Airbnb']))->assertStatus(202);
    drainSync();

    $conflict = OverbookingConflict::query()->where('status', 'open')->firstOrFail();
    expect($staff->notifications()->where('type', 'like', '%OverbookingConflictNotification')->count())->toBe(1);

    $this->actingAs($staff)->get('/app/channels')->assertOk()
        ->assertSee('No room for')
        ->assertSee('No unit is free for these nights');

    // a unit appears → it is offered, and seating it goes through the inventory path
    $u2 = Unit::create(['property_id' => $s['property']->id, 'room_type_id' => $s['roomType']->id, 'code' => 'U2']);
    app(AvailabilityService::class)->recompute($s['roomType']->id, '2026-09-01', '2026-09-10');
    $this->actingAs($staff)->get('/app/channels')->assertOk()->assertSee('Seat here');

    // a room is free now, but NOT the busy unit: the inventory path re-checks the unit under its lock, whatever the form sent
    $this->actingAs($staff)->post(route('app.channels.conflicts.seat', $conflict->id), ['unit_id' => $s['units'][0]->id])
        ->assertSessionHas('channels_error');
    expect($conflict->fresh()->status)->toBe(OverbookingConflict::STATUS_OPEN);

    $this->actingAs($staff)->post(route('app.channels.conflicts.seat', $conflict->id), ['unit_id' => $u2->id])
        ->assertRedirect()->assertSessionHas('channels_notice');

    $line = Reservation::query()->where('source', 'ota')->firstOrFail()->reservationUnits()->firstOrFail();
    expect($conflict->fresh()->status)->toBe(OverbookingConflict::STATUS_RESOLVED)
        ->and($line->status)->toBe('active')
        ->and($line->unit_id)->toBe($u2->id)
        ->and(soldOn($s['roomType']->id, '2026-09-01'))->toBe(2);
});

it('settles an overbooking handled outside Vyrobel, and refuses a second close', function () {
    config(['queue.default' => 'database']);
    ['scenario' => $s, 'channel' => $channel] = vy19Mapped(units: 1);
    app(BillingService::class)->ensurePlans();
    Subscription::create(['organization_id' => $s['org']->id, 'plan_id' => Plan::query()->where('code', 'pro_monthly')->firstOrFail()->id, 'status' => 'active']);
    $staff = operatorUser($s, [], 'Hotel Manager');
    book($s, ['unit_id' => $s['units'][0]->id]);
    postChannexWebhook($channel, channexBookingPayload())->assertStatus(202);
    drainSync();
    $conflict = OverbookingConflict::query()->where('status', 'open')->firstOrFail();

    $this->actingAs($staff)->post(route('app.channels.conflicts.settle', $conflict->id), ['resolution' => 'cancelled_external'])
        ->assertSessionHas('channels_notice');
    expect($conflict->fresh()->status)->toBe(OverbookingConflict::STATUS_RESOLVED)
        ->and($conflict->fresh()->resolution)->toBe('cancelled_external')
        ->and(soldOn($s['roomType']->id, '2026-09-01'))->toBe(1);   // settling moves no inventory

    $this->actingAs($staff)->post(route('app.channels.conflicts.settle', $conflict->id), ['resolution' => 'other'])
        ->assertSessionHas('channels_error');
    $this->actingAs($staff)->post(route('app.channels.conflicts.settle', $conflict->id), ['resolution' => 'made-up'])
        ->assertSessionHasErrors('resolution');
});
