<?php

use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Unit;
use App\Services\AssignmentService;
use App\Support\Guest\ArrivalPack;
use App\Support\Pdf\ArrivalPackDocument;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// GUEST CHECK-IN + ARRIVAL INFO (Phase 4b · SG4 + Guest Portal batch 2 · GATE 2). Guarantees proven here:
//   • ONLINE CHECK-IN is the GUEST's pre-check-in intent (stamps guest_checked_in_at) — it is NOT the operator's
//     authoritative check-in (status stays 'confirmed'). The ID is a REAL capture (encrypted, register-only,
//     pending — never "verified"; the vault details are in GuestCheckinIdVaultTest); delivery is BY EMAIL.
//   • DOOR-CODE ISOLATION: the arrival pack — especially the door code — shows ONLY for the authed guest's OWN
//     booking (foreign → 404), and only inside the arrival window (withheld before it; never fabricated).

if (! function_exists('arrGuest')) {
    function arrGuest(Guest $g, string $email): Guest
    {
        $g->update(['email' => $email, 'first_name' => 'Ada', 'last_name' => 'Lovelace']);
        $g->password = 'guest-password-1234';
        $g->email_verified_at = now();
        $g->save();

        return $g->fresh();
    }
}

if (! function_exists('arrBook')) {
    function arrBook(array $s, Guest $guest, Unit $unit, string $in = '2026-09-05', string $out = '2026-09-08'): Reservation
    {
        return app(AssignmentService::class)->createBooking(
            ['property_id' => $s['property']->id, 'currency' => 'EUR', 'check_in' => $in, 'check_out' => $out, 'lead_guest_id' => $guest->getKey(), 'source' => 'direct'],
            [['room_type_id' => $s['roomType']->id, 'unit_id' => $unit->id, 'rate_plan_id' => $s['ratePlan']->id, 'check_in' => $in, 'check_out' => $out, 'price_minor' => 10000, 'currency' => 'EUR']],
        );
    }
}

// ─────────────────────────────── ONLINE CHECK-IN ───────────────────────────────

// ── The guest's pre-check-in stamps a flag — it is NOT the operator's authoritative check-in ──────
it('records a guest pre-check-in without performing the operator’s authoritative check-in', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->actingAs($a, 'guest')->post(route('guest.checkin.submit', $reservation->getKey()))->assertRedirect();

    $fresh = $reservation->fresh();
    expect($fresh->guest_checked_in_at)->not->toBeNull();   // the guest's submitted intent is recorded…
    expect($fresh->status)->toBe('confirmed');              // …but the booking's status is UNTOUCHED (operator owns that)
});

// ── The 4-step wizard renders; ID is a real capture (register-only), delivery is by EMAIL, no fake SMS ──
it('shows the check-in wizard with a real, honest ID capture and email delivery', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->actingAs($a, 'guest')->get(route('guest.checkin', $reservation->getKey()))
        ->assertOk()
        ->assertSee('Online check-in')
        ->assertSee('Add your ID')                                          // the real ID step
        ->assertSee('deleted 30 days after checkout')                       // the real retention promise
        ->assertSee('Door code by email')                                  // 🪤 delivery by EMAIL, not SMS
        ->assertDontSee('coming soon')                                     // no honest-stub any more — it's real
        ->assertDontSee('by SMS')                                          // no fabricated SMS channel
        ->assertDontSee('verified');                                       // captured, never "verified" (#39)
});

// ── A second submit is idempotent (no re-stamp, no error) ─────────────────────────────────────────
it('is idempotent on a repeated pre-check-in', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->actingAs($a, 'guest')->post(route('guest.checkin.submit', $reservation->getKey()))->assertRedirect();
    $first = $reservation->fresh()->guest_checked_in_at;
    $this->actingAs($a, 'guest')->post(route('guest.checkin.submit', $reservation->getKey()))->assertRedirect();

    expect($reservation->fresh()->guest_checked_in_at->equalTo($first))->toBeTrue();   // unchanged
});

// ── ISOLATION: a guest can't check in / view another guest's booking ──────────────────────────────
it('404s when a guest checks in another guest’s booking', function () {
    $s = seedScenario(2);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $b = Guest::create(['email' => 'bob@example.test', 'first_name' => 'Bob', 'last_name' => 'Vale']);
    $bRes = arrBook($s, $b, $s['units'][1]);

    $this->actingAs($a, 'guest')->get(route('guest.checkin', $bRes->getKey()))->assertNotFound();
    $this->actingAs($a, 'guest')->post(route('guest.checkin.submit', $bRes->getKey()))->assertNotFound();
    expect($bRes->fresh()->guest_checked_in_at)->toBeNull();   // untouched
});

// ─────────────────────────────── ARRIVAL INFO / DOOR CODE ───────────────────────────────

// ── Within the arrival window, the owned booking's real door code + wifi show ─────────────────────
it('shows the door code and wifi for an owned booking inside the arrival window', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $s['units'][0]->update(['door_code' => '2468', 'wifi_ssid' => 'Seaside-Guest', 'wifi_password' => 'welcome2026']);
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->travelTo(CarbonImmutable::parse('2026-09-06'));   // inside the stay
    $this->actingAs($a, 'guest')->get(route('guest.arrival', $reservation->getKey()))
        ->assertOk()
        ->assertSee('2468')            // the real door code
        ->assertSee('Seaside-Guest');  // the wifi
    $this->travelBack();
});

// ── TIMING: the same owned booking withholds the code well before arrival (never fabricated) ──────
it('withholds the door code before the arrival window opens', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $s['units'][0]->update(['door_code' => '2468', 'wifi_ssid' => 'Seaside-Guest', 'wifi_password' => 'welcome2026']);
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->travelTo(CarbonImmutable::parse('2026-08-01'));   // weeks before check-in
    $this->actingAs($a, 'guest')->get(route('guest.arrival', $reservation->getKey()))
        ->assertOk()
        ->assertDontSee('2468')                        // code withheld
        ->assertSee('closer to arrival');              // honest copy instead
    $this->travelBack();
});

// ── No fabricated code: an owned booking whose unit has no code says so honestly ──────────────────
it('never fabricates a door code when the unit has none', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    // units[0] has NO door_code set
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->travelTo(CarbonImmutable::parse('2026-09-06'));
    $this->actingAs($a, 'guest')->get(route('guest.arrival', $reservation->getKey()))
        ->assertOk()
        ->assertSee('Collect your key at reception');   // honest — no invented code
    $this->travelBack();
});

// ── DOOR-CODE ISOLATION (the sensitive one, mutation-proven): A cannot see B's arrival/door code ──
it('404s when a guest opens another guest’s arrival info (door code isolation)', function () {
    $s = seedScenario(2);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $b = Guest::create(['email' => 'bob@example.test', 'first_name' => 'Bob', 'last_name' => 'Vale']);
    $s['units'][0]->update(['door_code' => 'AAA-OWN']);
    $s['units'][1]->update(['door_code' => 'BBB-SECRET']);
    $aRes = arrBook($s, $a, $s['units'][0]);
    $bRes = arrBook($s, $b, $s['units'][1]);

    $this->travelTo(CarbonImmutable::parse('2026-09-06'));
    $this->actingAs($a, 'guest')->get(route('guest.arrival', $aRes->getKey()))->assertOk()->assertSee('AAA-OWN');   // own → shown
    $this->actingAs($a, 'guest')->get(route('guest.arrival', $bRes->getKey()))->assertNotFound();                   // foreign → 404
    $this->travelBack();
});

// ─────────────────────────────── ARRIVAL GUIDE PDF (GATE 2) ───────────────────────────────

// ── The printable guide downloads for an owned booking (real PDF, guest-scoped) ────────────────────
it('downloads the arrival guide PDF for an owned booking', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $s['units'][0]->update(['door_code' => '2468', 'wifi_ssid' => 'Seaside-Guest', 'wifi_password' => 'welcome2026']);
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->travelTo(CarbonImmutable::parse('2026-09-06'));
    $response = $this->actingAs($a, 'guest')->get(route('guest.arrival.pdf', $reservation->getKey()));
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->headers->get('content-disposition'))->toContain('attachment');
    $this->travelBack();
});

// ── 🔒 #33 — the PDF shows the code INSIDE the window but OMITS it before (same gate as the screen) ──
it('gates the door code on the arrival PDF exactly like the screen', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $s['units'][0]->update(['door_code' => '2468', 'wifi_ssid' => 'Seaside-Guest', 'wifi_password' => 'welcome2026']);
    $reservation = arrBook($s, $a, $s['units'][0])->load(['property', 'reservationUnits.unit', 'leadGuest']);

    // Inside the window → the guide carries the real code + wifi.
    $inside = view('pdfs.arrival', ArrivalPackDocument::data($reservation, CarbonImmutable::parse('2026-09-06')))->render();
    expect($inside)->toContain('2468')->toContain('Seaside-Guest');

    // Weeks before → the shareable file NEVER carries the code; it prints the honest state.
    $before = view('pdfs.arrival', ArrivalPackDocument::data($reservation, CarbonImmutable::parse('2026-08-01')))->render();
    expect($before)->not->toContain('2468')->toContain('unlock');
});

// ── ISOLATION: a guest cannot download another guest's arrival PDF ─────────────────────────────────
it('404s downloading another guest’s arrival PDF', function () {
    $s = seedScenario(2);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $b = Guest::create(['email' => 'bob@example.test', 'first_name' => 'Bob', 'last_name' => 'Vale']);
    $s['units'][1]->update(['door_code' => 'BBB-SECRET']);
    $bRes = arrBook($s, $b, $s['units'][1]);

    $this->travelTo(CarbonImmutable::parse('2026-09-06'));
    $this->actingAs($a, 'guest')->get(route('guest.arrival.pdf', $bRes->getKey()))->assertNotFound();
    $this->travelBack();
});

// ── SCREEN == PDF: the withheld state names the gate's OWN date on BOTH surfaces ──────────────────
// G3: the PDF printed "from {released_from}" while the SCREEN said only "as your stay approaches" — the two
// surfaces disagreed about the one fact a locked-out guest needs. Both now read the date from ArrivalPack, so
// neither can drift from the window that actually withholds the code, and neither restates a fixed interval
// (the "48h" literal fixed at G2 mirrored LEAD_DAYS and would have lied the moment that constant moved).
it('names the same real unlock date on the arrival screen and the arrival PDF (#33, SCREEN==PDF)', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $s['units'][0]->update(['door_code' => '2468', 'wifi_ssid' => 'Seaside-Guest', 'wifi_password' => 'welcome2026']);
    $reservation = arrBook($s, $a, $s['units'][0])->load(['property', 'reservationUnits.unit', 'leadGuest']);

    $before = CarbonImmutable::parse('2026-08-01');
    $expected = CarbonImmutable::parse('2026-09-05')->subDays(ArrivalPack::LEAD_DAYS)->format('D, j M');

    $this->travelTo($before);
    $screen = $this->actingAs($a, 'guest')->get(route('guest.arrival', $reservation->getKey()))->assertOk()->getContent();
    $this->travelBack();
    $pdf = view('pdfs.arrival', ArrivalPackDocument::data($reservation, $before))->render();

    foreach (['screen' => $screen, 'pdf' => $pdf] as $surface => $html) {
        expect($html)->toContain($expected)          // the gate's own released_from, on BOTH
            ->and($html)->not->toContain('2468')     // …and the code on NEITHER
            ->and($html)->not->toContain('48h');     // …and no restated fixed interval
    }
});

// ── §N.4k + keyboard: the check-in form's two a11y contracts, asserted on the RENDERED page ───────
// G4 found both by driving the page, and both are invisible to php -l / PHPStan / Pint / a Blade compile:
//
//  1. ENTER MUST NOT COMPLETE CHECK-IN FROM AN EARLIER STEP. This is ONE form spanning three steps with a
//     single submit, so implicit submission fired the REAL write from the phone field on step 1 — saving the
//     phone, stamping guest_checked_in_at (once-only) and finishing check-in before the guest ever saw the ID
//     or arrival steps. The stepper now swallows Enter and advances instead. The guard binds by id, so the
//     id and the handler must both survive.
//  2. THE ID UPLOAD MUST STAY KEYBOARD-REACHABLE. It shipped as `hidden` (= display:none), which removes it
//     from the tab order entirely, and its wrapping <label> is not focusable — a keyboard-only guest could
//     not upload an ID at all. Visually hidden but focusable instead ("appearance:none, never display:none").
it('keeps the check-in form Enter-safe and its ID upload keyboard-reachable', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $reservation = arrBook($s, $a, $s['units'][0]);

    $this->travelTo(CarbonImmutable::parse('2026-09-04'));
    $html = $this->actingAs($a, 'guest')->get(route('guest.checkin', $reservation->getKey()))->assertOk()->getContent();
    $this->travelBack();

    // (1) the Enter guard is present AND bound to a form that exists
    expect($html)->toContain('id="ci-form"')
        ->and($html)->toContain("form.addEventListener('keydown'")
        ->and($html)->toContain('vyCiCurrent');

    // (2) the file input is visually hidden, NOT display:none-hidden, and keeps its label
    expect($html)->toContain('name="id_photo"')
        ->and($html)->toContain('class="ci-file"')
        ->and($html)->not->toContain('name="id_photo" accept="image/*" capture="environment" hidden');

    // the drop zone shows a focus ring when the input inside it takes focus
    expect($html)->toContain('.ci-idzone:focus-within');
});

// ── ⚠️ PDF-SWEEP GATE — #33 AT THE DATA LAYER, NOT ONLY AT THE VIEW ───────────────────────────────
// ArrivalPack::for() nulls the door code, wifi and arrival notes outside the release window, and BOTH
// consumers (guest/arrival.blade.php and pdfs/arrival.blade.php) ALSO gate on `$pack['released']`.
//
// ⚠️ That belt-and-braces is exactly why the data-layer gate was INVISIBLE TO THE SUITE: deleting it
// (`'door_code' => $code`) left 25 tests green across GuestArrivalCheckinTest, GuestReservationTest and
// GuestTripsTest — including the one named "withholds the door code until the arrival window opens (#33)" —
// because the view still refused to print it. Nothing is leaking today; the point is that the SECOND layer
// could be removed, or a new surface could read $pack['door_code'] trusting it to be safe, and no test
// would notice. This guard asserts the CONTRACT of the data itself, with no view in the way.
it('withholds the arrival secrets from the ArrivalPack DATA outside the window, not just from the view (#33)', function () {
    $s = seedScenario(1);
    $a = arrGuest($s['guest'], 'ada@example.test');
    $s['units'][0]->update([
        'door_code' => '447291', 'wifi_ssid' => 'SeasideGuest',
        'wifi_password' => 'sunrise-tide-88', 'arrival_notes' => 'Key safe is left of the blue door',
    ]);
    $reservation = arrBook($s, $a, $s['units'][0])->fresh();

    // The secret is genuinely reachable — without this the assertions below could pass vacuously.
    expect($reservation->reservationUnits()->first()->unit->door_code)->toBe('447291');

    $checkIn = CarbonImmutable::parse($reservation->check_in);

    // OUTSIDE the window — the DATA carries nothing, whatever a view might do with it.
    $before = ArrivalPack::for($reservation, $checkIn->subDays(ArrivalPack::LEAD_DAYS + 1));
    expect($before['released'])->toBeFalse()
        ->and($before['door_code'])->toBeNull()
        ->and($before['wifi_ssid'])->toBeNull()
        ->and($before['wifi_password'])->toBeNull()
        ->and($before['arrival_notes'])->toBeNull()
        // …and it still says WHETHER a code exists, so the page can be honest without leaking it.
        ->and($before['has_code'])->toBeTrue();

    // INSIDE the window — released.
    $inside = ArrivalPack::for($reservation, $checkIn->subDays(ArrivalPack::LEAD_DAYS));
    expect($inside['released'])->toBeTrue()
        ->and($inside['door_code'])->toBe('447291')
        ->and($inside['wifi_ssid'])->toBe('SeasideGuest');
});

it('welcomes the guest by their own name when the property has no usable display name', function () {
    $s = seedScenario(1);
    $guest = arrGuest($s['guest'], 'unnamed-stay@example.test');
    $stay = arrBook($s, $guest, $s['units'][0]);
    $s['property']->update(['name' => '  ']);

    $this->actingAs($guest, 'guest')->get(route('guest.arrival', $stay->getKey()))
        ->assertOk()->assertSeeText('Welcome, Ada');
    $this->get(route('guest.checkin', $stay->getKey()))
        ->assertOk()->assertSeeText('Check in online before you travel.');
    $this->get(route('guest.extras', $stay->getKey()))
        ->assertOk()->assertSeeText('Add a few extras to your stay');
});
