<?php

declare(strict_types=1);

use App\Events\DomainEventRecorded;
use App\Models\AuditEvent;
use App\Models\DomainEvent;
use App\Models\FolioItem;
use App\Models\RateCalendar;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Restriction;
use App\Models\RoomType;
use App\Models\Unit;
use App\Models\UnitRateOverride;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\AvailabilityService;
use App\Services\RateAndRestrictionService;
use App\Support\Authorization\ReservationRead;
use App\Support\Money\Money;
use App\Support\Money\MoneyFormatter;
use App\Support\Operator\CalendarReturn;
use App\Support\Pricing\NightlyRate;
use App\Support\Pricing\StayRoomCharge;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DatabaseTransactions::class);

// ⚠️⚠️ 2026-12-07 — THE FOUNDER'S TWO REPORTS ON BOOKING A ROOM.
//   (1) The Calendar's New reservation dialog: "saved nightly rates are reset or not retrieved after refreshing … all existing rates
//       configured in Rates & Availability [must be] automatically retrieved and displayed when clicking Check rack … an editable
//       price field … these price adjustments apply exclusively to the individual reservation without affecting the original
//       rates configured in Rates & Availability".
//   (2) The New reservation page: "clicking Check rack … incorrectly redirects the user to the Calendar page … the entire
//       reservation creation process must be completed directly from the Reservations page".
// 🔬 Before: the dialog showed only stay totals (never a nightly rate), a typed price lived nowhere across Check rack or a refresh,
//    the only price box wrote Rates & Availability for every night of the stay, and the page's "Check the rack" was a link to the
//    Calendar. Test clock: 1 Aug 2026; prices are set for September (seedScenario's availability window is 1–10 Sep).

/** A scenario priced through the Rates write itself: €100 on weekdays, €130 on Friday and Saturday nights (1–30 Sep). */
function rpScenario(int $units = 2): array
{
    $s = seedScenario($units);
    app(RateAndRestrictionService::class)->setRateWeekendAware($s['ratePlan'], '2026-09-01', '2026-09-30', Money::of(10000, 'EUR'), Money::of(13000, 'EUR'));

    return $s;
}

/** A Thursday-to-Sunday stay in the priced window: Thu €100 + Fri €130 + Sat €130 = €360. */
const RP_CI = '2026-09-03';
const RP_CO = '2026-09-06';

/** What a stay costs by the Rates & Availability rows themselves (Fri/Sat = the weekend), summed independently of the code under test. */
function rpExpected(string $ci, string $co): int
{
    $sum = 0;
    for ($d = CarbonImmutable::parse($ci); $d->lt(CarbonImmutable::parse($co)); $d = $d->addDay()) {
        $sum += in_array($d->dayOfWeekIso, [5, 6], true) ? 13000 : 10000;
    }

    return $sum;
}

/** The base of a booking POST from the New reservation page. */
function rpBooking(array $s, array $overrides = []): array
{
    return array_merge([
        'check_in' => RP_CI, 'check_out' => RP_CO,
        'room_type_id' => $s['roomType']->id, 'unit_id' => $s['units'][0]->id,
        'guest_first_name' => 'Rosalind', 'guest_last_name' => 'Quarterman',
        'adults' => '2', 'children' => '0', 'source' => 'direct',
    ], $overrides);
}

/** Every rate row this scenario has — what "Rates & Availability unchanged" is compared on, column by column. */
function rpRateRows(array $s): array
{
    $rows = [
        'rate_calendar' => DB::table('rate_calendar')->where('rate_plan_id', $s['ratePlan']->id)->orderBy('date')->get()->map(fn ($r): array => (array) $r)->all(),
        'unit_rate_overrides' => DB::table('unit_rate_overrides')->where('rate_plan_id', $s['ratePlan']->id)->orderBy('date')->get()->map(fn ($r): array => (array) $r)->all(),
        'rate_plans' => DB::table('rate_plans')->where('room_type_id', $s['roomType']->id)->orderBy('id')->get()->map(fn ($r): array => (array) $r)->all(),
    ];
    if (Schema::hasTable('rate_seasons')) {
        $rows['rate_seasons'] = DB::table('rate_seasons')->where('organization_id', $s['org']->id)->orderBy('id')->get()->map(fn ($r): array => (array) $r)->all();
    }

    return $rows;
}

function rpCalendar(User $user, string $query): string
{
    return (string) test()->actingAs($user)->get(route('app.calendar').$query)->assertOk()->getContent();
}

function rpWizard(User $user, string $query = '?check_in='.RP_CI.'&check_out='.RP_CO): string
{
    return (string) test()->actingAs($user)->get(route('app.reservations.create').$query)->assertOk()->getContent();
}

function rpBoot(string $html): array
{
    preg_match('~<script type="application/json" id="vy-nr-boot">(.*?)</script>~s', $html, $m);

    return (array) json_decode($m[1] ?? '{}', true);
}

const RP_DIALOG = '?start=2026-09-01&days=7&new=1&ci='.RP_CI.'&co='.RP_CO;

// ── ONE derivation: what is shown is what is charged ─────────────────────────────────────────────

it('⚠️ reads a stay night by night exactly as the one-night resolver does — the unit’s own price, else the type’s, else nothing', function () {
    $s = rpScenario();
    // a unit price on one night, and a night with no price at all
    UnitRateOverride::create(['rate_plan_id' => $s['ratePlan']->id, 'unit_id' => $s['units'][0]->id, 'date' => '2026-09-04', 'price_minor' => 15500, 'currency' => 'EUR']);
    RateCalendar::query()->where('rate_plan_id', $s['ratePlan']->id)->whereDate('date', '2026-09-08')->delete();

    $unit = NightlyRate::forStay($s['ratePlan']->id, $s['units'][0]->id, '2026-09-01', '2026-09-10');
    $type = NightlyRate::forStay($s['ratePlan']->id, null, '2026-09-01', '2026-09-10');

    expect(array_keys($unit))->toHaveCount(9);
    foreach ($unit as $date => $minor) {
        expect($minor)->toBe(NightlyRate::forUnit($s['ratePlan']->id, $s['units'][0]->id, $date))
            ->and($type[$date])->toBe(NightlyRate::forType($s['ratePlan']->id, $date));
    }
    expect($unit['2026-09-04'])->toBe(15500)->and($type['2026-09-04'])->toBe(13000)->and($unit['2026-09-08'])->toBeNull();
});

it('⚠️⚠️ shows on the Calendar dialog the rates set in Rates & Availability — weekend uplift included — and charges exactly that', function () {
    $s = rpScenario();
    $expected = rpExpected(RP_CI, RP_CO);
    expect($expected)->toBe(36000);   // the fixture is what this test says it is: one weekday, two weekend nights

    $html = rpCalendar(operatorUser($s, [], 'Front Desk'), RP_DIALOG);

    // 🔬 before: only the stay's total — never the nightly rates behind it
    expect($html)->toContain('data-total="'.MoneyFormatter::display($expected, 'EUR').'"')
        ->toContain('€100.00–€130.00 a night');

    // …and the booking the dialog sends is charged that same figure (no price is sent — the write derives it)
    $this->actingAs(operatorUser($s, [], 'Front Desk'))->post(route('app.reservations.create'), rpBooking($s, [
        'return' => CalendarReturn::TOKEN, 'return_start' => '2026-09-01', 'return_days' => '7',
    ]))->assertRedirect();

    $r = Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail();
    expect((int) ReservationUnit::query()->where('reservation_id', $r->id)->value('price_minor'))->toBe($expected)
        ->and((int) $r->total_minor)->toBe($expected);
});

it('⚠️⚠️ shows on the New reservation page the same nightly rates and total the booking is charged', function () {
    $s = rpScenario();
    $html = rpWizard(operatorUser($s, [], 'Front Desk'));
    $boot = rpBoot($html);

    expect($html)->toContain('€100.00–€130.00 a night')->toContain(MoneyFormatter::display(36000, 'EUR'))
        // ⚠️ 2026-12-08 (D-RACK-TOTAL-COPY): every unit's stay charge as StayRoomCharge::rack() gives it — read by the script, not derived
        ->and(array_values((array) $boot['roomTypes'][$s['roomType']->id]['rack'][$s['ratePlan']->id]))->toBe(array_fill(0, count($s['units']), 36000))
        // the nights differ, so the booking-only rate box starts empty rather than at a price nobody set
        ->and($boot['roomTypes'][$s['roomType']->id]['planNightly'][$s['ratePlan']->id] ?? null)->toBe('');

    $this->actingAs(operatorUser($s, [], 'Front Desk'))->post(route('app.reservations.create'), rpBooking($s))->assertRedirect();
    expect((int) Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail()->total_minor)->toBe(36000);
});

it('shows a unit’s own price — not the type’s — where Rates & Availability has one, and charges it', function () {
    $s = rpScenario();
    foreach (['2026-09-03', '2026-09-04', '2026-09-05'] as $d) {
        UnitRateOverride::create(['rate_plan_id' => $s['ratePlan']->id, 'unit_id' => $s['units'][0]->id, 'date' => $d, 'price_minor' => 9000, 'currency' => 'EUR']);
    }

    $html = rpCalendar(operatorUser($s, [], 'Hotel Manager'), RP_DIALOG.'&unit='.$s['units'][0]->id);
    expect($html)->toContain('data-rate="90.00"')->toContain('€90.00 a night')->toContain('data-total="€270.00"')
        ->toContain('id="vy-rnr-nightly"')->toMatch('~id="vy-rnr-nightly"[^>]*value="90\.00"~');

    $this->actingAs(operatorUser($s, [], 'Front Desk'))->post(route('app.reservations.create'), rpBooking($s))->assertRedirect();
    expect((int) Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail()->total_minor)->toBe(27000);
});

// ── A nightly rate for ONE booking ───────────────────────────────────────────────────────────────

it('⚠️⚠️ charges a nightly rate typed for one booking on every night of it — and only that booking', function () {
    $s = rpScenario();
    $manager = operatorUser($s, [], 'Hotel Manager');

    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => '150']))
        ->assertRedirect()->assertSessionHasNoErrors();
    $typed = Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail();

    // the line, the folio's room charge and the total: €150 × 3 nights
    expect((int) ReservationUnit::query()->where('reservation_id', $typed->id)->value('price_minor'))->toBe(45000)
        ->and((int) $typed->total_minor)->toBe(45000)
        ->and((int) FolioItem::query()->whereHas('folio', fn ($q) => $q->where('reservation_id', $typed->id))->where('type', 'room')->sum('amount_minor'))->toBe(45000);

    // the next booking, on the other unit, without a typed rate: the rack rate, untouched by the first
    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['unit_id' => $s['units'][1]->id, 'guest_first_name' => 'Other']))
        ->assertRedirect();
    $next = Reservation::query()->where('organization_id', $s['org']->id)->where('id', '!=', $typed->id)->latest('created_at')->firstOrFail();
    expect((int) $next->total_minor)->toBe(36000);
});

it('⚠️⚠️ leaves Rates & Availability exactly as it was — no rate, unit price, season or plan is written by a typed rate', function () {
    $s = rpScenario();
    UnitRateOverride::create(['rate_plan_id' => $s['ratePlan']->id, 'unit_id' => $s['units'][1]->id, 'date' => '2026-09-04', 'price_minor' => 11100, 'currency' => 'EUR']);
    $before = rpRateRows($s);
    expect($before['rate_calendar'])->not->toBeEmpty();

    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => '55.50']))
        ->assertRedirect();

    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(1)
        ->and(rpRateRows($s))->toBe($before);
    // and what the Rates page and the next quote read is still the rack rate
    expect(NightlyRate::forType($s['ratePlan']->id, '2026-09-04'))->toBe(13000);
});

it('⚠️⚠️ refuses a nightly rate from someone who does not manage rates — a forged field books nothing', function (string $role) {
    $s = rpScenario();
    $before = rpRateRows($s);
    $user = operatorUser($s, [], $role);
    // ⚠️ asked inside the organisation (spatie teams mode): with no team set, every can() is a silent false
    app(PermissionRegistrar::class)->setPermissionsTeamId($s['org']->id);
    expect($user->can('reservations.create'))->toBeTrue()->and($user->can('rates.manage'))->toBeFalse();

    $this->actingAs($user)->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => '1']))
        ->assertRedirect(route('app.reservations.create', ['check_in' => RP_CI, 'check_out' => RP_CO]))
        ->assertSessionHas('new_reservation_notice', fn (string $n): bool => str_contains($n, 'only someone who manages rates'));

    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(0)
        ->and(rpRateRows($s))->toBe($before)
        ->and(AuditEvent::query()->where('action', 'reservation.rate_overridden')->where('organization_id', $s['org']->id)->count())->toBe(0);

    // the same booking without the field is theirs to make, at the rack rate
    $this->actingAs($user)->post(route('app.reservations.create'), rpBooking($s))->assertRedirect();
    expect((int) Reservation::query()->where('organization_id', $s['org']->id)->firstOrFail()->total_minor)->toBe(36000);
})->with(['Front Desk', 'Reservation Agent']);

it('refuses a typed rate that is not a price within the bound, and books nothing', function (string $typed) {
    $s = rpScenario();

    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => $typed]))
        ->assertRedirect(route('app.reservations.create', ['check_in' => RP_CI, 'check_out' => RP_CO]))
        ->assertSessionHas('new_reservation_notice', fn (string $n): bool => str_contains($n, 'enter the nightly rate as a price above zero'));

    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(0);
})->with(['zero' => '0', 'negative' => '-50', 'words' => 'cheap', 'over the bound' => '1000000.01']);

it('takes the bound itself, and records nothing when the typed rate comes to the rack charge', function () {
    $s = rpScenario();
    $manager = operatorUser($s, [], 'Hotel Manager');

    // 3 × €120 = €360 = the rack charge (100 + 130 + 130): no override, nothing recorded
    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => '120.00']))->assertRedirect();
    $r = Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail();
    expect((int) $r->total_minor)->toBe(36000)
        ->and(AuditEvent::query()->where('action', 'reservation.rate_overridden')->where('subject_id', $r->id)->exists())->toBeFalse();

    // the bound itself is a price
    expect(StayRoomCharge::nightly('1000000'))->toBe(StayRoomCharge::MAX_NIGHTLY_MINOR)
        ->and(StayRoomCharge::nightly('1000000.01'))->toBeNull();
});

it('⚠️⚠️ records who typed the rate, the rack charge and the applied one — and nothing about the guest', function () {
    $s = rpScenario();
    $manager = operatorUser($s, [], 'Hotel Manager');

    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => '150', 'guest_email' => 'rosalind.q@example.test']))
        ->assertRedirect();
    $r = Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail();

    $audit = AuditEvent::query()->where('action', 'reservation.rate_overridden')->where('subject_id', $r->id)->firstOrFail();
    expect((string) $audit->actor_id)->toBe((string) $manager->id)
        ->and($audit->before)->toBe(['price_minor' => 36000])
        ->and($audit->after)->toMatchArray(['rack_minor' => 36000, 'nightly_minor' => 15000, 'applied_minor' => 45000, 'nights' => 3,
            'currency' => 'EUR', 'unit_id' => (string) $s['units'][0]->id, 'rate_plan_id' => (string) $s['ratePlan']->id]);

    $event = DomainEvent::query()->where('event_type', 'reservation.rate_overridden')->where('subject_id', $r->id)->firstOrFail();
    expect($event->payload)->toMatchArray(['rack_minor' => 36000, 'nightly_minor' => 15000, 'applied_minor' => 45000]);

    // #28 — no name, email or guest id in either record
    $written = json_encode([$audit->before, $audit->after, $event->payload]);
    expect((string) $r->lead_guest_id)->not->toBe('');
    foreach (['Rosalind', 'Quarterman', 'rosalind.q@example.test', (string) $r->lead_guest_id] as $pii) {
        expect($written)->not->toContain($pii);
    }
});

it('⚠️ refuses, in the service, a booking-only rate the line is not charged — the record can never state a rate it did not apply', function () {
    $s = rpScenario();
    $count = Reservation::query()->where('organization_id', $s['org']->id)->count();

    expect(fn () => app(AssignmentService::class)->createBooking(
        ['guest_id' => $s['guest']->id, 'source' => 'direct', 'currency' => 'EUR'],
        [['room_type_id' => $s['roomType']->id, 'unit_id' => $s['units'][0]->id, 'rate_plan_id' => $s['ratePlan']->id,
            'check_in' => RP_CI, 'check_out' => RP_CO, 'price_minor' => 1, 'currency' => 'EUR',
            'rate_override' => ['rack_minor' => 36000, 'nightly_minor' => 15000, 'nights' => 3]]],
    ))->toThrow(InvalidArgumentException::class);

    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe($count);
});

// ── The box: who sees it, and that it survives Check rack and a refresh ─────────────────────────

it('⚠️⚠️ gives the nightly rate box to whoever manages rates, starting at the rack rate — and only reads the rate to anyone else', function () {
    $s = rpScenario();
    $query = '?start=2026-09-01&days=7&new=1&ci=2026-09-01&co=2026-09-03&unit='.$s['units'][0]->id;   // Tue + Wed: €100 a night

    $managerHtml = rpCalendar(operatorUser($s, [], 'Hotel Manager'), $query);
    expect($managerHtml)->toMatch('~id="vy-rnr-nightly"[^>]*value="100\.00"~')
        ->toContain('name="nightly_rate"')->toContain('Nightly rate for this booking')
        ->toContain('the rates on the Rates page stay as they are');

    $deskHtml = rpCalendar(operatorUser($s, [], 'Front Desk'), $query);
    expect($deskHtml)->toContain('€100.00 a night')
        ->not->toContain('id="vy-rnr-nightly"')->not->toContain('name="nightly_rate"')->not->toContain('name="rate"');
});

it('⚠️⚠️ keeps a typed rate across Check rack and a refresh — in the address, checked, and only for whoever manages rates', function () {
    $s = rpScenario();
    $query = '?start=2026-09-01&days=7&new=1&kept=1&ci=2026-09-01&co=2026-09-03&unit='.$s['units'][0]->id.'&rate=95';

    $html = rpCalendar(operatorUser($s, [], 'Hotel Manager'), $query);
    expect($html)->toMatch('~id="vy-rnr-nightly"[^>]*value="95\.00"~')
        ->toMatch('~name="rate" value="95\.00"~')                // rides the next Check rack
        ->toMatch('~name="nightly_rate" value="95\.00"~')        // and the booking
        ->toContain('€190.00')                                   // the total at the typed rate
        ->toContain('At the rack rate: €200.00');

    // not a price → left out; and nobody else's page takes one at all
    expect(rpCalendar(operatorUser($s, [], 'Hotel Manager'), str_replace('rate=95', 'rate=lots', $query)))->toMatch('~id="vy-rnr-nightly"[^>]*value="100\.00"~');
    // ⚠️ a rate in someone else's address is not theirs: their dialog shows and books the rack rate (€200.00), never €190.00
    expect(rpCalendar(operatorUser($s, [], 'Front Desk'), $query))->not->toContain('95.00')->not->toContain('€190.00')->toContain('data-total="€200.00"');

    // the way back into the dialog from its Set price / Apply season carries it the same checked way
    $back = fn (string $rate): string => CalendarReturn::dialog(Request::create('/', 'POST', ['return_start' => '2026-09-01', 'return_days' => '7',
        'return_check_in' => '2026-09-01', 'return_check_out' => '2026-09-03', 'return_rate' => $rate]));
    expect($back('95'))->toContain('rate=95.00')->toContain('kept=1')
        ->and($back('nonsense'))->not->toContain('rate=');
});

it('brings a refused booking’s typed rate back to the New reservation page', function () {
    $s = rpScenario();
    $manager = operatorUser($s, [], 'Hotel Manager');

    // a guest with no name is refused — the typed rate comes back with the rest
    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => '150', 'guest_first_name' => '', 'guest_last_name' => '']))
        ->assertRedirect();
    $html = (string) $this->actingAs($manager)->get(route('app.reservations.create', ['check_in' => RP_CI, 'check_out' => RP_CO]))->assertOk()->getContent();

    expect(rpBoot($html)['restore']['nightlyRate'] ?? null)->toBe('150');
});

// ── The New reservation page: the rack is shown HERE, and the booking stays here ─────────────────

it('⚠️⚠️ shows the rack for the stay on the New reservation page — never a link away to the Calendar', function () {
    $s = rpScenario();
    $html = rpWizard(operatorUser($s, [], 'Front Desk'));

    // 🔬 before: <a class="vy-nr-link" href="…/app/calendar" target="_blank">Check the rack</a>
    expect($html)->not->toContain('href="'.route('app.calendar').'"')->not->toContain('opens in a new tab')
        ->toContain('aria-controls="vy-nr-rack"')->toContain('>Check rack</button>')
        ->toContain('id="vy-nr-rack"')
        // night by night: the Thursday, Friday and Saturday, each with the rooms left and its rate
        ->toContain('Thu 3 Sep')->toContain('Fri 4 Sep')->toContain('Sat 5 Sep')->not->toContain('Sun 6 Sep')
        ->toContain('2 left')->toMatch('~2 left</span>\s*<span class="vy-nr-rack-price">€130\.00</span>~')
        ->toMatch('~2 left</span>\s*<span class="vy-nr-rack-price">€100\.00</span>~');
});

it('says Full on a night with nothing left, and No price on a night Rates & Availability has not priced', function () {
    $s = rpScenario(1);
    RateCalendar::query()->where('rate_plan_id', $s['ratePlan']->id)->whereDate('date', '2026-09-08')->delete();
    book($s, ['check_in' => '2026-09-07', 'check_out' => '2026-09-08']);

    $html = rpWizard(operatorUser($s, [], 'Front Desk'), '?check_in=2026-09-07&check_out=2026-09-09');
    expect($html)->toMatch('~is-full">\s*<span class="vy-nr-rack-left">Full</span>\s*<span class="vy-nr-rack-price">€100\.00</span>~')
        ->toMatch('~<span class="vy-nr-rack-left">1 left</span>\s*<span class="vy-nr-rack-price">No price</span>~');
});

it('⚠️⚠️ gives the New reservation page the same booking-only rate box, for whoever manages rates only', function () {
    $s = rpScenario();
    $stay = '?check_in=2026-09-01&check_out=2026-09-03';   // €100 a night

    $manager = rpWizard(operatorUser($s, [], 'Hotel Manager'), $stay);
    expect($manager)->toContain('id="vy-nr-nightly"')->toContain('name="nightly_rate"')
        ->and(rpBoot($manager)['canOverride'])->toBeTrue()
        ->and(rpBoot($manager)['roomTypes'][$s['roomType']->id]['planNightly'][$s['ratePlan']->id])->toBe('100.00');

    $desk = rpWizard(operatorUser($s, [], 'Front Desk'), $stay);
    expect($desk)->not->toContain('id="vy-nr-nightly"')->not->toContain('name="nightly_rate"')
        ->and(rpBoot($desk)['canOverride'])->toBeFalse();
});

it('⚠️⚠️ books from the New reservation page and stays there — with or without a typed rate', function () {
    $s = rpScenario();
    $manager = operatorUser($s, [], 'Hotel Manager');

    foreach ([[], ['nightly_rate' => '150', 'unit_id' => $s['units'][1]->id]] as $extra) {
        $earlier = Reservation::query()->where('organization_id', $s['org']->id)->pluck('id')->all();
        $response = $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, $extra));
        // the booking this post made (two made in the same second tie on created_at)
        $r = Reservation::query()->where('organization_id', $s['org']->id)->whereNotIn('id', $earlier)->sole();
        $response->assertRedirect(route('app.reservations.create', ['created' => $r->id]));
        expect((string) $response->headers->get('Location'))->toStartWith(url('/app/reservations/create'))->not->toContain('/app/calendar');
    }
});

it('⚠️ still takes a booking made on the Calendar back to the Calendar — a typed rate changes nothing about the way back', function () {
    $s = rpScenario();

    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.reservations.create'), rpBooking($s, [
        'nightly_rate' => '150', 'return' => CalendarReturn::TOKEN, 'return_start' => '2026-09-01', 'return_days' => '7',
    ]))->assertRedirect(route('app.calendar', ['start' => '2026-09-01', 'days' => 7]))->assertSessionHas('calendar_created');

    expect((int) Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail()->total_minor)->toBe(45000);
});

// ── The review's two fixes (2026-12-07, before any browser) ────────────────────────────────────────────────────────

it('⚠️ asks once which units have a price of their own — never once per free unit on the Calendar dialog', function () {
    // 🔬 found in review: the dialog asked `unit_rate_overrides` once for EVERY free unit; a 120-unit property paid 120 queries
    $overrideReads = function (int $units): int {
        $s = rpScenario($units);
        $user = operatorUser($s, [], 'Front Desk');
        DB::flushQueryLog();
        DB::enableQueryLog();
        rpCalendar($user, RP_DIALOG);
        $n = count(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains((string) $q['query'], 'unit_rate_overrides')));
        DB::disableQueryLog();

        return $n;
    };

    $one = $overrideReads(1);
    expect($one)->toBeGreaterThan(0)              // the batch read is really there
        ->and($overrideReads(6))->toBe($one);     // …and does not grow with the units
});

it('⚠️⚠️ keeps the record of a typed rate with its booking — even when a listener of the confirmed booking fails', function () {
    // 🔬 found in review: the record was written AFTER the confirmed booking's synchronous listeners; one that threw left a
    //    committed booking at the typed price with no record of who typed it
    $s = rpScenario();
    Event::listen(DomainEventRecorded::class, function (DomainEventRecorded $e): void {
        if ($e->domainEvent->event_type === 'reservation.confirmed') {
            throw new RuntimeException('a listener failed');
        }
    });

    expect(fn () => app(AssignmentService::class)->createBooking(
        ['property_id' => (string) $s['property']->id, 'lead_guest_id' => $s['guest']->id, 'source' => 'direct', 'currency' => 'EUR',
            'check_in' => RP_CI, 'check_out' => RP_CO, 'adults' => 2, 'children' => 0],
        [['room_type_id' => $s['roomType']->id, 'unit_id' => $s['units'][0]->id, 'rate_plan_id' => $s['ratePlan']->id,
            'check_in' => RP_CI, 'check_out' => RP_CO, 'price_minor' => 45000, 'currency' => 'EUR',
            'rate_override' => ['rack_minor' => 36000, 'nightly_minor' => 15000, 'nights' => 3]]],
    ))->toThrow(RuntimeException::class, 'a listener failed');

    // the booking committed at the typed price (the listener ran after the commit) — and its record is there with it
    $r = Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail();
    expect((int) ReservationUnit::query()->where('reservation_id', $r->id)->value('price_minor'))->toBe(45000);
    $audit = AuditEvent::query()->where('action', 'reservation.rate_overridden')->where('subject_id', $r->id)->first();
    expect($audit)->not->toBeNull()
        ->and($audit->after)->toMatchArray(['rack_minor' => 36000, 'nightly_minor' => 15000, 'applied_minor' => 45000]);
    expect(DomainEvent::query()->where('event_type', 'reservation.rate_overridden')->where('subject_id', $r->id)->exists())->toBeTrue();
});

// ── 2026-12-08 — A ROOM TYPE WITH NO PRICE: "Offer both, booking-only first" (the founder) ───────────────────────────────
// Whoever manages rates may book a room type Rates & Availability has not priced for these nights at a nightly price typed for
// that booking only; nothing is written to Rates; the record says there was no usual price. Anyone else is refused.

/** The scenario with NO price at all for September (its plan exists; no rate row is written). */
function rpUnpriced(int $units = 2): array
{
    return seedScenario($units);
}

it('⚠️⚠️ books a room type with no price at a nightly price typed for that booking only — and writes nothing to Rates', function () {
    $s = rpUnpriced();
    $manager = operatorUser($s, [], 'Hotel Manager');
    $before = rpRateRows($s);

    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['nightly_rate' => '90']))
        ->assertRedirect()->assertSessionHasNoErrors();
    $r = Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail();

    // €90 × 3 nights, on the line, the total and the folio's room charge — on the room type's main plan
    $line = ReservationUnit::query()->where('reservation_id', $r->id)->firstOrFail();
    expect((int) $line->price_minor)->toBe(27000)
        ->and((string) $line->rate_plan_id)->toBe((string) $s['ratePlan']->id)
        ->and((int) $r->total_minor)->toBe(27000)
        ->and((int) FolioItem::query()->whereHas('folio', fn ($q) => $q->where('reservation_id', $r->id))->where('type', 'room')->sum('amount_minor'))->toBe(27000);

    // the record: there was no usual price — never a made-up one
    $audit = AuditEvent::query()->where('action', 'reservation.rate_overridden')->where('subject_id', $r->id)->firstOrFail();
    expect($audit->before)->toBe(['price_minor' => null])
        ->and($audit->after)->toMatchArray(['rack_minor' => null, 'nightly_minor' => 9000, 'applied_minor' => 27000, 'nights' => 3]);
    expect(DomainEvent::query()->where('event_type', 'reservation.rate_overridden')->where('subject_id', $r->id)->firstOrFail()->payload)
        ->toMatchArray(['rack_minor' => null, 'nightly_minor' => 9000, 'applied_minor' => 27000]);

    // Rates & Availability exactly as it was — still no price for anyone else
    expect(rpRateRows($s))->toBe($before);
});

it('⚠️⚠️ refuses a room type with no price to anyone who does not manage rates — typed price or not — and books nothing', function (string $role) {
    $s = rpUnpriced();
    $user = operatorUser($s, [], $role);
    app(PermissionRegistrar::class)->setPermissionsTeamId($s['org']->id);
    expect($user->can('reservations.create'))->toBeTrue()->and($user->can('rates.manage'))->toBeFalse();

    foreach ([[], ['nightly_rate' => '90']] as $extra) {
        $this->actingAs($user)->post(route('app.reservations.create'), rpBooking($s, $extra))
            ->assertRedirect()->assertSessionHas('new_reservation_notice', __('php/http/controllers/operator/reservation_create_controller.room_not_free_or_unpriced'));
    }
    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(0);
})->with(['Front Desk', 'Reservation Agent']);

it('⚠️ refuses a room type with no price when no nightly price is typed — never a booking charged nothing', function () {
    $s = rpUnpriced();

    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.reservations.create'), rpBooking($s))
        ->assertRedirect()->assertSessionHas('new_reservation_notice', __('php/http/controllers/operator/reservation_create_controller.unpriced_needs_rate'));

    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(0);
});

it('⚠️ refuses a room type with no plan at all — there is nothing to book its line on', function () {
    $s = rpUnpriced();
    $bare = RoomType::create(['property_id' => $s['property']->id, 'name' => 'No plan', 'kind' => 'room']);
    $unit = Unit::create(['property_id' => $s['property']->id, 'room_type_id' => $bare->id, 'code' => 'NP1']);
    app(AvailabilityService::class)->recompute($bare->id, '2026-09-01', '2026-09-10');

    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.reservations.create'), rpBooking($s, [
        'room_type_id' => $bare->id, 'unit_id' => $unit->id, 'nightly_rate' => '90',
    ]))->assertRedirect()->assertSessionHas('new_reservation_notice', __('php/http/controllers/operator/reservation_create_controller.room_not_free_or_unpriced'));

    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(0);
});

it('⚠️⚠️ lists a room type with no price on the Calendar dialog as "No price" — for whoever manages rates only', function () {
    $s = rpUnpriced();

    $manager = rpCalendar(operatorUser($s, [], 'Hotel Manager'), RP_DIALOG);
    expect($manager)->toContain('data-unpriced="1"')
        ->toContain(e(__('php/livewire/reservation_rack.no_price_short')))
        ->toContain(e(__('livewire/operator/partials/rack-new-reservation.book_at_own_price')));

    $desk = rpCalendar(operatorUser($s, [], 'Front Desk'), RP_DIALOG);
    expect($desk)->not->toContain('data-unpriced="1"')
        ->not->toContain(e(__('livewire/operator/partials/rack-new-reservation.book_at_own_price')));
});

it('⚠️⚠️ offers a room type with no price on the New reservation page — for whoever manages rates only, with no rack charge', function () {
    $s = rpUnpriced();
    $stay = '?check_in='.RP_CI.'&check_out='.RP_CO;

    $boot = rpBoot(rpWizard(operatorUser($s, [], 'Hotel Manager'), $stay));
    $rt = $boot['roomTypes'][$s['roomType']->id] ?? null;
    expect($rt)->not->toBeNull()
        ->and($rt['unpriced'])->toBeTrue()
        ->and((array) $rt['rack'])->toBe([]);

    // ⚠️ 2026-12-08 (seen in the browser): the summary's "At the rack rate" line waits for a price in Rates — it read "€0.00"
    expect(rpWizard(operatorUser($s, [], 'Hotel Manager'), $stay))
        ->toMatch('~x-show="[^"]*! unpriced\(\)"[^>]*><span>'.preg_quote(e(__('livewire/operator/new-reservation.rack_total_was_label')), '~').'</span>~');

    $desk = rpBoot(rpWizard(operatorUser($s, [], 'Front Desk'), $stay));
    expect($desk['roomTypes'][$s['roomType']->id] ?? null)->toBeNull();
});

it('⚠️⚠️ brings a refused booking from the Calendar dialog BACK to the dialog — same stay, unit and typed rate (D-RACK-REFUSAL-RETURN)', function () {
    $s = rpUnpriced();
    $manager = operatorUser($s, [], 'Hotel Manager');
    $back = [
        'return' => CalendarReturn::TOKEN, 'return_start' => '2026-09-01', 'return_days' => '7',
        'return_check_in' => RP_CI, 'return_check_out' => RP_CO, 'return_unit' => $s['units'][1]->id, 'return_rate' => '',
    ];

    // no typed price on a room type with none: refused, and back in the dialog — not the full New reservation form
    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['unit_id' => $s['units'][1]->id] + $back))
        ->assertRedirect(route('app.calendar', ['start' => '2026-09-01', 'days' => 7, 'new' => 1, 'ci' => RP_CI, 'co' => RP_CO, 'unit' => $s['units'][1]->id, 'kept' => 1]))
        ->assertSessionHas('calendar_dialog_error', __('php/http/controllers/operator/reservation_create_controller.unpriced_needs_rate'));

    // a refused typed rate comes back with it
    $this->actingAs($manager)->post(route('app.reservations.create'), rpBooking($s, ['unit_id' => $s['units'][1]->id, 'nightly_rate' => 'lots'] + array_merge($back, ['return_rate' => '95'])))
        ->assertRedirect(route('app.calendar', ['start' => '2026-09-01', 'days' => 7, 'new' => 1, 'ci' => RP_CI, 'co' => RP_CO, 'unit' => $s['units'][1]->id, 'rate' => '95.00', 'kept' => 1]))
        ->assertSessionHas('calendar_dialog_error');

    expect(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(0);
});

it('⚠️ still takes a refusal on the stay’s rules to the FULL form, even from the Calendar dialog — the override is chosen only there', function () {
    $s = rpScenario();
    Restriction::query()->updateOrCreate(
        ['room_type_id' => (string) $s['roomType']->id, 'rate_plan_id' => null, 'date' => RP_CI],
        ['min_stay' => 7, 'organization_id' => (string) $s['org']->id],
    );

    $response = $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->post(route('app.reservations.create'), rpBooking($s, [
        'return' => CalendarReturn::TOKEN, 'return_start' => '2026-09-01', 'return_days' => '7',
        'return_check_in' => RP_CI, 'return_check_out' => RP_CO, 'return_unit' => $s['units'][0]->id,
    ]))->assertRedirect()->assertSessionHas('restriction_breaches');

    expect((string) $response->headers->get('Location'))->toStartWith(url('/app/reservations/create'))->not->toContain('/app/calendar')
        ->and(Reservation::query()->where('organization_id', $s['org']->id)->count())->toBe(0);
});

it('⚠️⚠️ ends a booking on the "Reservation confirmed" card with "Back to Reservations" — and never shows it to someone the list refuses', function () {
    $s = rpScenario();
    $manager = operatorUser($s, [], 'Hotel Manager');
    $label = e(__('livewire/operator/new-reservation.back_to_reservations'));
    $done = function (User $user, int $unit) use ($s): string {
        $this->actingAs($user)->post(route('app.reservations.create'), rpBooking($s, ['unit_id' => $s['units'][$unit]->id, 'guest_first_name' => 'R'.$unit]))
            ->assertRedirect();
        $r = Reservation::query()->where('organization_id', $s['org']->id)->latest('created_at')->firstOrFail();

        return (string) $this->actingAs($user)->get(route('app.reservations.create', ['created' => $r->id]))->assertOk()->getContent();
    };

    // the list lets a Hotel Manager in: the card links to it
    expect($done($manager, 0))->toContain('href="'.route('app.reservations').'" class="vy-nr-donebtn">'.$label.'</a>');

    // the same role, in this organisation only, without either of the list's permissions: the card still shows, with no link to a 403
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($s['org']->id);
    Role::query()->where('name', 'Hotel Manager')->where('organization_id', $s['org']->id)->firstOrFail()
        ->revokePermissionTo(ReservationRead::PERMISSIONS);
    $registrar->forgetCachedPermissions();
    $manager->unsetRelation('roles')->unsetRelation('permissions');
    expect(ReservationRead::allowed($manager))->toBeFalse()->and($manager->can('reservations.create'))->toBeTrue();

    expect($done($manager, 1))->toContain(e(__('livewire/operator/new-reservation.view_reservation')))->not->toContain($label);
});

it('⚠️ gives each free unit’s booking form on the Calendar dialog its OWN unit for the way back — not only the clicked one', function () {
    $s = rpScenario();

    $html = rpCalendar(operatorUser($s, [], 'Hotel Manager'), RP_DIALOG);   // no unit clicked
    foreach ($s['units'] as $unit) {
        expect($html)->toContain('name="return_unit" value="'.$unit->id.'"');
    }
});

it('⚠️ forgets the guest’s name the dialog kept in the tab once the booking is made (#28)', function () {
    $s = rpScenario();
    $user = operatorUser($s, [], 'Hotel Manager');
    $r = app(AssignmentService::class)->createBooking(
        ['property_id' => $s['property']->id, 'lead_guest_id' => $s['guest']->id, 'source' => 'direct', 'currency' => 'EUR', 'check_in' => RP_CI, 'check_out' => RP_CO],
        [['room_type_id' => $s['roomType']->id, 'unit_id' => $s['units'][0]->id, 'rate_plan_id' => $s['ratePlan']->id,
            'check_in' => RP_CI, 'check_out' => RP_CO, 'price_minor' => 36000, 'currency' => 'EUR']],
    );
    $forget = "sessionStorage.removeItem('vyrobel:rack-new-reservation:guest')";

    // (the plain page first: a session set by withSession() stays for every later request of the test)
    expect(rpCalendar($user, '?start=2026-09-01&days=7'))->not->toContain($forget);
    $made = (string) $this->actingAs($user)->withSession(['calendar_created' => (string) $r->id, 'folio_notice' => 'Booked.'])
        ->get(route('app.calendar', ['start' => '2026-09-01', 'days' => 7]))->assertOk()->getContent();
    expect($made)->toContain($forget);
});
