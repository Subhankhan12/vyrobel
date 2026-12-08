<?php

declare(strict_types=1);

use App\Models\AuditEvent;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AssignmentService;
use App\Support\Events\AuditEventRecorder;
use App\Support\Owner\OwnerTeamRole;
use App\Support\Pricing\BookingRateOverride;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

// ⚠️ 2026-12-08 — THE FOUNDER'S RULING (docs/memory/briefs/RACK-FOLLOWUPS-2026-12-08.md §8, "Yes, on their booking"): when a
//    booking on an owner's unit was made at a nightly price typed for that booking only, the owner's booking page says so,
//    in plain words. Amounts only — never who typed it, nothing about the guest (#28), nothing for a booking at the Rates price.
// 🔬 Before: the page showed a "Nightly rate" figure and nothing said it was not the Rates price.
//    Fixtures go through the real write (AssignmentService::createBooking with a `rate_override` line, as RackPricingTest does);
//    seedScenario()'s availability window is 1–10 Sep 2026, the test clock 1 Aug 2026.

const OSR_CI = '2026-09-03';
const OSR_CO = '2026-09-06';   // 3 nights

if (! function_exists('osrOwner')) {
    /** A linked owner-portal user who owns unit[$index] (owner + agreement via the shared ownUnit()). */
    function osrOwner(array $s, int $index): array
    {
        $owner = ownUnit($s['units'][$index]);
        $user = ownerActor($owner, $s);

        return ['user' => $user, 'owner' => $owner, 'unit' => $s['units'][$index]];
    }
}

if (! function_exists('osrLine')) {
    /**
     * One booking line on unit[$index]; with $nightly, a price typed for this booking only (`rate_override`), charged on
     * every night — exactly what ReservationCreateController::store() hands the service.
     */
    function osrLine(array $s, int $index, ?int $nightly = null, ?int $rack = null, string $ci = OSR_CI, string $co = OSR_CO): array
    {
        $nights = (int) CarbonImmutable::parse($ci)->diffInDays(CarbonImmutable::parse($co));

        return [
            'room_type_id' => $s['roomType']->id, 'unit_id' => $s['units'][$index]->id, 'rate_plan_id' => $s['ratePlan']->id,
            'check_in' => $ci, 'check_out' => $co, 'currency' => 'EUR',
            'price_minor' => $nightly !== null ? $nightly * $nights : 10000 * $nights,
        ] + ($nightly !== null ? ['rate_override' => ['rack_minor' => $rack, 'nightly_minor' => $nightly, 'nights' => $nights]] : []);
    }
}

if (! function_exists('osrBook')) {
    /** A booking made by $staff (the audit row's actor) through the real write. */
    function osrBook(array $s, User $staff, array $lines, string $ci = OSR_CI, string $co = OSR_CO): Reservation
    {
        test()->actingAs($staff);

        return app(AssignmentService::class)->createBooking([
            'property_id' => $s['property']->id, 'currency' => 'EUR', 'check_in' => $ci, 'check_out' => $co,
            'lead_guest_id' => $s['guest']->id, 'source' => 'direct', 'adults' => 2, 'children' => 0,
        ], $lines);
    }
}

if (! function_exists('osrPage')) {
    function osrPage(User $user, Reservation $r): string
    {
        return (string) test()->actingAs($user)->get(route('owner.bookings.show', $r->id))->assertOk()->getContent();
    }
}

/** Whitespace, and the block markers Livewire writes around an @if, between the unit's name and its sentence. */
const OSR_GAP = '(?:\s|<!--\[if ENDBLOCK\]><!\[endif\]-->)+';

const OSR_SPECIAL = 'Booked at a special rate: €90.00 a night (€270.00 for 3 nights; the usual price for these nights was €360.00).';

// ── The line, on the owner's own booking ─────────────────────────────────────────────────────────

it('⚠️⚠️ tells the owner their booking was made at a special rate — the nightly price, the stay at it, and the usual price for those nights', function () {
    $s = seedScenario(2);
    $a = osrOwner($s, 0);
    $staff = operatorUser($s, ['name' => 'Perpetua Ratesetter'], 'Hotel Manager');
    $r = osrBook($s, $staff, [osrLine($s, 0, 9000, 36000)]);

    $response = $this->actingAs($a['user'])->get(route('owner.bookings.show', $r->id))->assertOk();
    assertNoRawBlade($response);
    expect((string) $response->getContent())->toContain(e(OSR_SPECIAL));
});

it('names the unit in front of each sentence when the owner has more than one unit in the booking', function () {
    $s = seedScenario(2);
    $a = osrOwner($s, 0);
    $s['units'][1]->update(['owner_id' => $a['owner']->id]);   // the same owner's second unit
    $r = osrBook($s, operatorUser($s, [], 'Hotel Manager'), [osrLine($s, 0, 9000, 36000), osrLine($s, 1, 7500, 30000)]);

    expect(osrPage($a['user'], $r))
        ->toMatch('~<span style="font-weight:600">U1</span> ·'.OSR_GAP.preg_quote(e(OSR_SPECIAL), '~').'~')
        ->toMatch('~<span style="font-weight:600">U2</span> ·'.OSR_GAP.preg_quote(e('Booked at a special rate: €75.00 a night (€225.00 for 3 nights; the usual price for these nights was €300.00).'), '~').'~');
});

it('says "a night" and "this night" for a one-night stay', function () {
    $s = seedScenario(1);
    $a = osrOwner($s, 0);
    $r = osrBook($s, operatorUser($s, [], 'Hotel Manager'), [osrLine($s, 0, 9000, 10000, '2026-09-03', '2026-09-04')], '2026-09-03', '2026-09-04');

    expect(osrPage($a['user'], $r))
        ->toContain(e('Booked at a special rate: €90.00 a night (€90.00 for 1 night; the usual price for this night was €100.00).'));
});

it('⚠️ says nothing on a booking at the Rates price — even beside a special-rate booking in the same organisation', function () {
    $s = seedScenario(2);
    $a = osrOwner($s, 0);
    $staff = operatorUser($s, [], 'Hotel Manager');
    $special = osrBook($s, $staff, [osrLine($s, 1, 9000, 36000)]);   // unit 1 — another booking, same organisation
    $normal = osrBook($s, $staff, [osrLine($s, 0)]);                  // unit 0 — the owner's, at the Rates price

    expect(BookingRateOverride::forReservation($normal))->toBe([])
        ->and(BookingRateOverride::forReservation($special))->toHaveCount(1);

    expect(osrPage($a['user'], $normal))->not->toContain('Booked at a special rate')
        ->not->toContain('Booked at a rate set for this booking')
        ->not->toContain('price in Rates');
});

it('⚠️⚠️ with no usual price for those nights, says the rate was set for this booking and claims no usual price', function () {
    // ⚠️ The record a booking-only price on a room type with NO price in Rates leaves (being built in parallel, 2026-12-08):
    //    the same audit row with `rack_minor` ABSENT from the record and null in `before`. The service on this branch still
    //    refuses that shape, so the booking is made through the real write and its record through the real recorder, in the
    //    exact shape createBooking() writes (array_filter drops the null).
    $s = seedScenario(1);
    $a = osrOwner($s, 0);
    $staff = operatorUser($s, [], 'Hotel Manager');
    $r = osrBook($s, $staff, [array_merge(osrLine($s, 0), ['price_minor' => 27000])]);
    test()->actingAs($staff);
    app(AuditEventRecorder::class)->record('reservation.rate_overridden', $r, ['price_minor' => null], [
        'reference' => (string) $r->reference, 'room_type_id' => (string) $s['roomType']->id, 'unit_id' => (string) $s['units'][0]->id,
        'rate_plan_id' => (string) $s['ratePlan']->id, 'nights' => 3, 'nightly_minor' => 9000, 'applied_minor' => 27000, 'currency' => 'EUR',
    ]);

    expect(BookingRateOverride::forReservation($r))->toBe([[
        'unit_id' => (string) $s['units'][0]->id, 'nights' => 3, 'nightly_minor' => 9000, 'applied_minor' => 27000,
        'usual_minor' => null, 'currency' => 'EUR',
    ]]);

    expect(osrPage($a['user'], $r))
        ->toContain(e('Booked at a rate set for this booking: €90.00 a night (€270.00 for 3 nights). These nights had no price in Rates.'))
        ->not->toContain('usual price')
        ->not->toContain('Booked at a special rate');
});

// ── Whose facts: the owner's own unit, the reservation's own record, the organisation's own rows ─

it('⚠️⚠️ shows each owner only their own unit’s rate when one booking spans two owners’ units', function () {
    $s = seedScenario(2);
    $a = osrOwner($s, 0);
    $b = osrOwner($s, 1);
    $r = osrBook($s, operatorUser($s, [], 'Hotel Manager'), [osrLine($s, 0, 9000, 36000), osrLine($s, 1, 7500, 30000)]);

    $bSentence = 'Booked at a special rate: €75.00 a night (€225.00 for 3 nights; the usual price for these nights was €300.00).';

    expect(osrPage($a['user'], $r))->toContain(e(OSR_SPECIAL))->not->toContain('€75.00 a night')->not->toContain('€300.00');
    expect(osrPage($b['user'], $r))->toContain(e($bSentence))->not->toContain('€90.00 a night')->not->toContain('€360.00');
});

it('⚠️ never shows a second owner the first owner’s booking or its rate', function () {
    $s = seedScenario(2);
    $a = osrOwner($s, 0);
    $b = osrOwner($s, 1);
    $r = osrBook($s, operatorUser($s, [], 'Hotel Manager'), [osrLine($s, 0, 9000, 36000)]);

    $this->actingAs($b['user'])->get(route('owner.bookings.show', $r->id))->assertNotFound();
    $this->actingAs($a['user'])->get(route('owner.bookings.show', $r->id))->assertOk();
});

it('⚠️ reads only the reservation’s own organisation’s rows, and nothing outside its tenant context', function () {
    $s = seedScenario(1);
    $staff = operatorUser($s, [], 'Hotel Manager');
    $r = osrBook($s, $staff, [osrLine($s, 0)]);   // at the Rates price — no record of its own

    // a row naming this reservation under ANOTHER organisation is not this reservation's record
    AuditEvent::create([
        'organization_id' => (string) Str::ulid(), 'actor_type' => 'system', 'action' => 'reservation.rate_overridden',
        'subject_type' => $r->getMorphClass(), 'subject_id' => (string) $r->id, 'before' => ['price_minor' => 36000],
        'after' => ['unit_id' => (string) $s['units'][0]->id, 'nights' => 2, 'nightly_minor' => 1, 'applied_minor' => 2, 'rack_minor' => 36000, 'currency' => 'EUR'],
        'created_at' => now(),
    ]);
    // …nor is a row of this organisation, on this reservation, recorded under another action
    AuditEvent::create([
        'organization_id' => (string) $s['org']->id, 'actor_type' => 'system', 'action' => 'reservation.updated',
        'subject_type' => $r->getMorphClass(), 'subject_id' => (string) $r->id, 'before' => null,
        'after' => ['unit_id' => (string) $s['units'][0]->id, 'nights' => 2, 'nightly_minor' => 1, 'applied_minor' => 2, 'rack_minor' => 36000, 'currency' => 'EUR'],
        'created_at' => now(),
    ]);
    expect(BookingRateOverride::forReservation($r))->toBe([]);

    // a booking that has one, read with no tenant context or another organisation's: nothing (fail closed, never unscoped)
    $special = osrBook($s, $staff, [osrLine($s, 0, 9000, 36000, '2026-09-06', '2026-09-09')], '2026-09-06', '2026-09-09');
    expect(BookingRateOverride::forReservation($special))->toHaveCount(1);

    $tenant = app(TenantContext::class);
    $tenant->set((string) Str::ulid());
    expect(BookingRateOverride::forReservation($special))->toBe([]);
    $tenant->forget();
    expect(BookingRateOverride::forReservation($special))->toBe([]);
    $tenant->set((string) $s['org']->id);
});

it('states no figure a malformed record does not support', function () {
    $s = seedScenario(1);
    $staff = operatorUser($s, [], 'Hotel Manager');
    $r = osrBook($s, $staff, [osrLine($s, 0)]);
    test()->actingAs($staff);
    // a stay at the typed price would be 3 × €90 = €270; this record says €250
    app(AuditEventRecorder::class)->record('reservation.rate_overridden', $r, ['price_minor' => 36000], [
        'unit_id' => (string) $s['units'][0]->id, 'nights' => 3, 'nightly_minor' => 9000, 'applied_minor' => 25000, 'rack_minor' => 36000, 'currency' => 'EUR',
    ]);

    expect(BookingRateOverride::forReservation($r))->toBe([]);
});

it('shows a record that names no unit to no owner — it cannot be proven to be theirs', function () {
    $s = seedScenario(1);
    $a = osrOwner($s, 0);
    $staff = operatorUser($s, [], 'Hotel Manager');
    $r = osrBook($s, $staff, [array_merge(osrLine($s, 0), ['price_minor' => 27000])]);
    test()->actingAs($staff);
    app(AuditEventRecorder::class)->record('reservation.rate_overridden', $r, ['price_minor' => 36000], [
        'reference' => (string) $r->reference, 'room_type_id' => (string) $s['roomType']->id,
        'nights' => 3, 'nightly_minor' => 9000, 'applied_minor' => 27000, 'rack_minor' => 36000, 'currency' => 'EUR',
    ]);

    expect(BookingRateOverride::forReservation($r))->toHaveCount(1)
        ->and(BookingRateOverride::forUnits($r, [(string) $s['units'][0]->id]))->toBe([]);
    expect(osrPage($a['user'], $r))->not->toContain('Booked at a special rate');
});

// ── Never who typed it, never the guest ──────────────────────────────────────────────────────────

it('⚠️⚠️ never names who typed the rate — not on the page, not in what the reader returns — and nothing about the guest', function () {
    $s = seedScenario(1);
    $s['guest']->update(['email' => 'lars.andersen@example.test', 'phone' => '+4512345678']);
    $a = osrOwner($s, 0);
    $staff = operatorUser($s, ['name' => 'Perpetua Ratesetter', 'email' => 'perpetua.rates@example.test'], 'Hotel Manager');
    $r = osrBook($s, $staff, [osrLine($s, 0, 9000, 36000)]);

    $audit = AuditEvent::query()->where('action', 'reservation.rate_overridden')->where('subject_id', $r->id)->firstOrFail();
    expect((string) $audit->actor_id)->toBe((string) $staff->id);   // the record does carry the actor…

    $facts = BookingRateOverride::forReservation($r);
    expect(array_keys($facts[0]))->toBe(['unit_id', 'nights', 'nightly_minor', 'applied_minor', 'usual_minor', 'currency']);

    $html = osrPage($a['user'], $r);   // …the owner's page never shows it
    expect($html)->toContain(e(OSR_SPECIAL))
        ->not->toContain('Perpetua')->not->toContain('Ratesetter')->not->toContain('perpetua.rates@example.test')
        ->not->toContain((string) $staff->id)
        ->not->toContain('lars.andersen@example.test')->not->toContain('+4512345678');
});

// ── The owner's team: the page's own money rule ─────────────────────────────────────────────────

it('shows the line to every owner-team member who can open the booking (it shows them its money), and the page stays closed to an accountant', function () {
    // The page is gated `calendar.view` (primary owner, co-owner, view-only) and shows its money — the nightly rate and the
    // earnings — to everyone it opens for; nothing on it is gated further. The line follows that rule: no new gate.
    $s = seedScenario(1);
    $primary = ownerRoleUser($s, 0);
    $ownerId = (string) $s['units'][0]->fresh()->owner_id;
    $co = ownerSubUser($s, $ownerId, OwnerTeamRole::CO_OWNER);
    $view = ownerSubUser($s, $ownerId, OwnerTeamRole::VIEW_ONLY);
    $accountant = ownerSubUser($s, $ownerId, OwnerTeamRole::ACCOUNTANT);
    $r = osrBook($s, operatorUser($s, [], 'Hotel Manager'), [osrLine($s, 0, 9000, 36000)]);

    foreach ([$primary, $co, $view] as $member) {
        expect(osrPage($member, $r))->toContain(e(OSR_SPECIAL))->toContain('€90.00');
    }
    $this->actingAs($accountant)->get(route('owner.bookings.show', $r->id))->assertForbidden();
});
