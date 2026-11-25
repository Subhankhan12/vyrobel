<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operator;

use App\Exceptions\Booking\InventoryOversoldException;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\Unit;
use App\Services\ArrivalInfoService;
use App\Services\AvailabilityService;
use App\Services\OwnerUnitStatusService;
use App\Support\Events\AuditEventRecorder;
use App\Support\I18n\LocalDate;
use App\Support\Inventory\RoomCapacity;
use App\Support\Operator\OperatorWorkspace;
use App\Support\Property\PropertyContext;
use App\Support\Rates\RateScope;
use App\Support\Rates\RatesListParams;
use App\Support\Unit\InventoryDeletion;
use App\Support\Unit\RoomTypePricing;
use App\Support\Unit\UnitCodes;
use App\Support\Unit\UnitListParams;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * OPERATOR INVENTORY CREATION — room types, units and rate plans (P-6 · Gate 1).
 *
 * ⚠️⚠️ WHY THIS EXISTS. The reachability sweep proved that `RoomType`, `RatePlan` and `Channel` had NO
 * creation path anywhere in `app/`: the demo seeder built them directly, so the demo looked complete while
 * a real `/signup` tenant reached a property they could never make sellable. `BookingEngineService::search()`
 * iterates `RoomType` rows, so with none the storefront offers nothing — and `Unit` was transitively blocked,
 * because the only `Unit::create` in the codebase sat behind an OWNER's add-unit request that resolves a room
 * type the tenant could not create. ⚠️ Worse, the application INSTRUCTED the impossible: signup and the
 * portfolio both told the tenant to "add units, rates & channels to go live". A signposted missing feature is
 * worse than an absent one, because the tenant concludes they are failing.
 *
 * ⚠️ THE PATTERN IS BORROWED, NOT INVENTED (§N.8f). This is {@see PropertyController} in every respect that
 * matters: the workspace read-only guard first, `$request->validate()`, the parent resolved from the ACTOR'S
 * OWN SCOPE rather than a request id, `Model::create()` with `organization_id` auto-filled by
 * `BelongsToOrganization`, and a PRG redirect carrying a flash. There is no second pattern for the same kind
 * of work.
 *
 * ⚠️ TENANCY. Every parent is resolved through a tenant-scoped `findOrFail` from a STRING id — never a
 * route-model-bound model (#20) — so another organisation's room-type id simply 404s. The operator-realm
 * analogue of #28: the id in the request never widens what the actor can reach.
 *
 * ⚠️ AUTHORIZATION IS ON THE ROUTE (#30), not here: `can:units.manage` / `can:rates.manage`, which run after
 * the tenant middleware has set the spatie team.
 *
 * ⚠️ P-7 IS NOT DEPENDED ON. Per-property staff scoping (`property_user`) is currently GATED-UNREACHABLE —
 * its only writer requires a row only it could create — so every back-office user resolves to "all
 * properties". These actions therefore scope by ORGANISATION, which works. ⚠️ WHERE P-7 WOULD APPLY ONCE
 * FIXED: {@see resolveProperty()} — the `PropertyContext::id()` branch already honours the selected property,
 * and the single-property fallback would need to consult the actor's accessible ids rather than the org's.
 * That is the one place a later P-7 fix has to touch; it is deliberately not touched here.
 */
class InventoryActionController extends Controller
{
    /** The room-type kinds offered. A subset of the `room_types.kind` enum, matching PropertyController's TYPES idiom. */
    private const KINDS = ['room', 'apartment', 'villa', 'dorm'];

    /**
     * A room type's kind → the kind its units are written with. ⚠️ 2026-10-05 — the two enums differ in ONE word:
     * `room_types.kind` says `dorm`, `units.unit_kind` says `dorm_bed`. Units were written with the room type's kind as
     * it stood, so every unit added to a Dorm room type was refused by the database ("Data truncated for column
     * 'unit_kind'", a server error page) — 🔬 reproduced by UnitsPassFiveTest before this map existed.
     */
    private const UNIT_KIND = ['room' => 'room', 'apartment' => 'apartment', 'villa' => 'villa', 'dorm' => 'dorm_bed'];

    /** The units table's unique index on (property, code), as the database names it in a violation (MySQL and MariaDB alike). */
    private const UNIT_CODE_INDEX = 'units_property_id_code_unique';

    /** How far forward availability is materialised when a unit is added — the same year OwnerUnitRequestService uses. */
    private const AVAILABILITY_HORIZON_DAYS = 365;

    /**
     * ADD A ROOM TYPE — and, since 2026-10-05, its units in the same step (`unit_codes`, optional: "101-110"), so the
     * simplest setup is one dialog rather than two plus one per room (the founder: "Add inventory … is so confusing").
     * Nothing is written unless all of it can be: the codes are checked first, and the room type and its units are created
     * in one transaction with one availability recompute.
     */
    public function storeRoomType(Request $request, AvailabilityService $availability): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', 'in:'.implode(',', self::KINDS)],
            // ⚠️ Occupancy feeds search(): `max_adults >= adults` decides whether the room type is offered at
            // all, so a zero here would create inventory that can never match a real party.
            'max_adults' => ['required', 'integer', 'min:1', 'max:30'],
            'max_children' => ['required', 'integer', 'min:0', 'max:30'],
            // ⚠️ NOT ASKED FOR, AND NOT A CONSTANT EITHER. `std_occupancy` is RENDERED TO GUESTS on the
            // public room page ("Standard occupancy"), so a hidden default of 2 under a room type that sleeps
            // 4 would publish a figure nobody entered and nobody could see was wrong. It is derived from
            // `max_adults` below — one fewer field to fill, and it cannot disagree with what was entered.
            'std_occupancy' => ['nullable', 'integer', 'min:1', 'max:30'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:30'],
            'property_id' => ['nullable', 'string'],
            'unit_codes' => ['nullable', 'string', 'max:2000'],
        ]);

        $property = $this->resolveProperty($request);
        $codes = trim((string) ($data['unit_codes'] ?? '')) !== ''
            ? $this->codesOrFail((string) $data['unit_codes'], (string) $property->getKey(), 'unit_codes')
            : [];

        $roomType = $this->sameCodeRefused('unit_codes', fn (): RoomType => DB::transaction(function () use ($data, $property, $codes, $availability): RoomType {
            $roomType = RoomType::create([
                'property_id' => $property->getKey(),
                'name' => $data['name'],
                'code' => $this->uniqueCode(RoomType::query()->where('property_id', $property->getKey()), $data['name'], 'RT'),
                'kind' => $data['kind'],
                'std_occupancy' => (int) ($data['std_occupancy'] ?? $data['max_adults']),
                'max_adults' => (int) $data['max_adults'],
                'max_children' => (int) $data['max_children'],
                'bedrooms' => isset($data['bedrooms']) ? (int) $data['bedrooms'] : null,
                'is_virtual' => false,
            ]);

            if ($codes !== []) {
                $this->createUnits($roomType, $codes, null, null, $availability);
            }

            return $roomType;
        }));

        return $this->listReturn($request, redirect()->to(route('app.units')))->with('units_notice', $codes === []
            ? __('php/http/controllers/operator/inventory_action_controller.room_type_added', ['name' => $roomType->name])
            : trans_choice('php/http/controllers/operator/inventory_action_controller.room_type_added_with_units', count($codes),
                ['count' => count($codes), 'name' => $roomType->name, 'codes' => UnitCodes::summary($codes)]));
    }

    /**
     * ADD UNITS — one code, a list or a range ("101-110, 120"; {@see UnitCodes}), all to one room type, in one transaction
     * with one availability recompute. A name is taken only when ONE unit is added; several are named by their codes.
     */
    public function storeUnit(Request $request, AvailabilityService $availability): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $data = $request->validate([
            'room_type_id' => ['required', 'string'],
            'code' => ['required', 'string', 'max:2000'],
            'name' => ['nullable', 'string', 'max:255'],
            'max_occupancy' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        // ⚠️ FROM A STRING ID, INSIDE THE ACTOR'S PROPERTIES. The global organization scope makes another org's id a
        // 404, and the property is read off the ROOM TYPE rather than the request — so a unit can never be attached to a
        // property the room type does not belong to. ⚠️ 2026-09-30 (DEC-k, his ruling): this lookup used the tenant scope
        // ONLY, so staff limited to one property could add a unit to another's room type by posting its id, while every
        // other unit write resolved inside the person's properties. Now the same rule as theirs.
        $roomType = $this->accessibleRoomType($data['room_type_id']);

        // ⚠️ 2026-09-30 — THE DATABASE WAS THE ONLY CHECK. `units` is unique on (property, code), so a code already used
        // in the property reached the unique index and came back as a 500. Refused here with a sentence instead — every
        // code of the list, scoped to the ROOM TYPE's property (the units are created there).
        $codes = $this->codesOrFail($data['code'], (string) $roomType->property_id, 'code');

        // ⚠️ ONE TRANSACTION, AND THE REASON IS SPECIFIC. The units are written and then availability is
        // recomputed; if the recompute threw in between, the tenant would own units that the storefront
        // can never offer — inventory that exists and is silently unsellable, which is the exact shape of
        // the defect this gate exists to remove. Mutation found the ordering: with the room-type lookup
        // broken, `Unit::create` had already run before `recompute()` raised, leaving a cross-org row
        // behind a 404 response.
        $this->sameCodeRefused('code', fn () => DB::transaction(fn () => $this->createUnits($roomType, $codes,
            count($codes) === 1 ? ($data['name'] ?? null) : null,
            isset($data['max_occupancy']) ? (int) $data['max_occupancy'] : null,
            $availability)));

        $priced = in_array((string) $roomType->getKey(), RoomTypePricing::pricedIds([(string) $roomType->getKey()]), true);
        $one = count($codes) === 1;
        $notice = match (true) {
            $one && $priced => __('php/http/controllers/operator/inventory_action_controller.unit_added_bookable', ['code' => $codes[0], 'room_type' => $roomType->name]),
            $one => __('php/http/controllers/operator/inventory_action_controller.unit_added_needs_prices', ['code' => $codes[0], 'room_type' => $roomType->name]),
            $priced => trans_choice('php/http/controllers/operator/inventory_action_controller.units_added_bookable', count($codes),
                ['count' => count($codes), 'room_type' => $roomType->name, 'codes' => UnitCodes::summary($codes)]),
            default => trans_choice('php/http/controllers/operator/inventory_action_controller.units_added_needs_prices', count($codes),
                ['count' => count($codes), 'room_type' => $roomType->name, 'codes' => UnitCodes::summary($codes)]),
        };

        return $this->listReturn($request, redirect()->to(route('app.units')))->with('units_notice', $notice);
    }

    /**
     * DELETE A UNIT (2026-10-05, the founder: "there must be an option to edit and delete the unit").
     *
     * ⚠️⚠️ ONLY A UNIT NOTHING HAS RECORDED. {@see InventoryDeletion::unitBlockers()} holds why (the schema cascades a
     * unit's history and orphans a sold stay's room); this action asks it again INSIDE the transaction, with the unit's row
     * locked — 📖 InnoDB checks a new booking line's foreign key with a shared lock on this row, so a booking racing the
     * delete either commits first (and is seen here) or waits and then fails loudly on the missing unit. Never neither.
     *
     * ⚠️ A REAL DELETE, not a soft one: `units` is unique on (property, code) INCLUDING soft-deleted rows, so a code
     * deleted softly could never be used again — and nothing refers to this row. The audit row keeps what it was.
     */
    public function destroyUnit(Request $request, AvailabilityService $availability, AuditEventRecorder $audit, string $unit): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $model = $this->accessibleUnit($unit);   // property-scoped → another property's id 404s (DEC-k)

        $oversell = null;
        $blockers = DB::transaction(function () use ($model, $availability, $audit, &$oversell): array {
            $locked = Unit::query()->whereKey($model->getKey())->lockForUpdate()->firstOrFail();
            $blockers = InventoryDeletion::unitBlockers([(string) $locked->getKey()])[(string) $locked->getKey()] ?? [];
            if ($blockers !== []) {
                return $blockers;
            }
            // ⚠️⚠️ D-VY03-NOT-EXAMINED (closed 2026-11-25) — an EMPTY unit can still be needed: the bookings with no room yet count on the
            //    room type's capacity, and deleting a room they rely on would leave more bookings than rooms, in silence.
            $impact = RoomCapacity::ifPaused((string) $locked->room_type_id, (string) $locked->getKey(), CarbonImmutable::today(), null, lock: true);
            if ($impact['nights'] > 0) {
                $oversell = $impact;

                return [];
            }

            $before = [
                'code' => (string) $locked->code,
                'name' => $locked->name,
                'room_type_id' => (string) $locked->room_type_id,
                'property_id' => (string) $locked->property_id,
                'max_occupancy' => (int) $locked->max_occupancy,
            ];
            $locked->amenities()->detach();
            $locked->forceDelete();

            // its room type sells one fewer from today (the past has no availability to change: nothing was booked)
            $availability->recompute(
                (string) $locked->room_type_id,
                CarbonImmutable::today()->toDateString(),
                CarbonImmutable::today()->addDays(self::AVAILABILITY_HORIZON_DAYS)->toDateString(),
            );

            // PII-safe: a unit's code, name and size are neither guest nor contact data.
            $audit->record('unit.deleted', $locked, $before, null);

            return [];
        });

        $back = $this->listReturn($request, redirect()->to(route('app.units')));

        if ($oversell !== null) {
            return $back->with('units_error', $this->oversellSentence('unit_delete_oversells', (string) $model->code, $oversell['nights'], $oversell['first_night']));
        }

        if ($blockers !== []) {
            return $back->with('units_error', $model->is_active
                ? __('php/http/controllers/operator/inventory_action_controller.unit_delete_blocked_active', ['code' => $model->code, 'blockers' => InventoryDeletion::sentence($blockers)])
                : __('php/http/controllers/operator/inventory_action_controller.unit_delete_blocked_paused', ['code' => $model->code, 'blockers' => InventoryDeletion::sentence($blockers)]));
        }

        return $back->with('units_notice', __('php/http/controllers/operator/inventory_action_controller.unit_deleted', ['code' => $model->code]));
    }

    /**
     * EDIT A ROOM TYPE (2026-10-05) — its name and who it sleeps; its KIND only while it has no units.
     *
     * ⚠️ Why the kind locks: each unit copied its room type's kind when it was added (a Dorm's units are dorm beds), so a
     * room type changed from Room to Villa would go on selling units that say "Room". ⚠️ `std_occupancy` is shown to guests
     * ("Standard occupancy"); it was DERIVED from the adults when the room type was added ({@see storeRoomType()}), so while
     * it still equals them it follows them — a value set some other way is kept, never above the new adults.
     */
    public function updateRoomType(Request $request, AuditEventRecorder $audit, string $roomType): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $model = $this->accessibleRoomType($roomType);   // DEC-k — inside the person's properties

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['nullable', 'in:'.implode(',', self::KINDS)],
            'max_adults' => ['required', 'integer', 'min:1', 'max:30'],
            'max_children' => ['required', 'integer', 'min:0', 'max:30'],
        ]);

        $kind = (string) ($data['kind'] ?? $model->kind);
        if ($kind !== (string) $model->kind && Unit::withTrashed()->where('room_type_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['kind' => __('php/http/controllers/operator/inventory_action_controller.kind_locked',
                ['kind_plural' => InventoryDeletion::kindPlural((string) $model->kind)])]);
        }

        $fields = ['name', 'kind', 'max_adults', 'max_children', 'std_occupancy'];
        $before = $model->only($fields);
        $adults = (int) $data['max_adults'];
        $std = (int) $model->std_occupancy === (int) $model->max_adults ? $adults : min((int) $model->std_occupancy, $adults);

        $model->update([
            'name' => $data['name'],
            'kind' => $kind,
            'max_adults' => $adults,
            'max_children' => (int) $data['max_children'],
            'std_occupancy' => max(1, $std),
        ]);

        // PII-safe: a room type's name and sizes are neither guest nor contact data.
        $audit->record('room_type.updated', $model, $before, $model->only($fields));

        return $this->listReturn($request, redirect()->to(route('app.units')))
            ->with('units_notice', __('php/http/controllers/operator/inventory_action_controller.room_type_updated', ['name' => $model->name]));
    }

    /**
     * DELETE A ROOM TYPE (2026-10-05) — only an EMPTY one: no unit (a soft-deleted one included — the database would
     * cascade it), no booking, nothing else on record ({@see InventoryDeletion::roomTypeBlockers()}). ⚠️⚠️ The reason it
     * must be checked: `reservation_units.room_type_id` CASCADEs — deleting a room type with history would delete sold
     * stays. What goes with an empty one is its configuration: rate plans, nightly prices, seasons, restrictions,
     * availability rows, amenities and photos (their files once the delete has committed).
     */
    public function destroyRoomType(Request $request, AuditEventRecorder $audit, string $roomType): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $model = $this->accessibleRoomType($roomType);   // DEC-k
        $files = [];

        $blockers = DB::transaction(function () use ($model, $audit, &$files): array {
            $locked = RoomType::query()->whereKey($model->getKey())->lockForUpdate()->firstOrFail();
            $blockers = InventoryDeletion::roomTypeBlockers([(string) $locked->getKey()])[(string) $locked->getKey()] ?? [];
            if ($blockers !== []) {
                return $blockers;
            }

            $photos = Media::withTrashed()->where('mediable_type', $locked->getMorphClass())->where('mediable_id', $locked->getKey());
            $files = $photos->get(['disk', 'path'])->map(fn (Media $m): array => [(string) $m->disk, (string) $m->path])->all();
            $photos->forceDelete();
            $locked->amenities()->detach();

            $before = $locked->only(['name', 'kind', 'property_id', 'max_adults', 'max_children']);
            $locked->forceDelete();

            $audit->record('room_type.deleted', $locked, $before, null);

            return [];
        });

        $back = $this->listReturn($request, redirect()->to(route('app.units')));

        if ($blockers !== []) {
            $hasUnits = Unit::withTrashed()->where('room_type_id', $model->getKey())->exists();

            return $back->with('units_error', $hasUnits
                ? __('php/http/controllers/operator/inventory_action_controller.room_type_delete_blocked_has_units', ['name' => $model->name, 'blockers' => InventoryDeletion::sentence($blockers)])
                : __('php/http/controllers/operator/inventory_action_controller.room_type_delete_blocked', ['name' => $model->name, 'blockers' => InventoryDeletion::sentence($blockers)]));
        }

        foreach ($files as [$disk, $path]) {
            Storage::disk($disk)->delete($path);
        }

        return $back->with('units_notice', __('php/http/controllers/operator/inventory_action_controller.room_type_deleted', ['name' => $model->name]));
    }

    public function storeRatePlan(Request $request, AuditEventRecorder $audit): RedirectResponse
    {
        if ($guard = $this->readOnly('rates', $request)) {
            return $guard;
        }

        $data = $request->validate([
            'room_type_id' => ['required', 'string'],
            'name' => ['required', 'string', 'max:255'],
            'is_refundable' => ['nullable', 'boolean'],
        ]);

        // ⚠️ DEC-l (2026-09-30) — inside the person's properties, not merely the organisation.
        $roomType = app(RateScope::class)->roomType($data['room_type_id']);
        $property = Property::query()->findOrFail((string) $roomType->property_id);

        // ⚠️ MONEY. The currency is taken from the PROPERTY, never from the request — a rate plan in a
        // different currency from its property would price a stay in the wrong money, and `priceOver()` sums
        // `rate_calendar.price_minor` without re-checking. ⚠️ `is_active` must be true or
        // `cheapestRatePlan()` skips the plan and the room type is silently unsellable. No price is set
        // here: prices are `rate_calendar` rows, written through the existing certified
        // RateAndRestrictionService path.
        $ratePlan = RatePlan::create([
            'property_id' => $property->getKey(),
            'room_type_id' => $roomType->getKey(),
            'name' => $data['name'],
            'code' => $this->uniqueCode(RatePlan::query()->where('room_type_id', $roomType->getKey()), $data['name'], 'RP'),
            'currency' => (string) $property->currency,
            // ⚠️ 2026-09-30 — this read `$data['is_refundable'] ?? true`: an UNTICKED box sends nothing, so switching
            //    Refundable off still made a refundable plan, every time. The form now always sends the switch's value.
            'is_refundable' => $request->boolean('is_refundable'),
            'is_active' => true,
        ]);

        // Who created which plan, on which terms — a rate plan decides what a guest can be charged, so it leaves a trail.
        $audit->record('rate_plan.created', $ratePlan, null, [
            'name' => (string) $ratePlan->name,
            'room_type_id' => (string) $roomType->getKey(),
            'currency' => (string) $ratePlan->currency,
            'is_refundable' => (bool) $ratePlan->is_refundable,
        ]);

        return RatesListParams::redirect($request)->with('rates_notice',
            // ⚠️ 2026-10-01 — this said "Set its nightly rates in the grid", which prices only each room type's MAIN plan.
            __('php/http/controllers/operator/inventory_action_controller.rate_plan_created', ['plan' => $ratePlan->name, 'room_type' => $roomType->name]));
    }

    /**
     * EDIT A UNIT (F-6) — the operator realm could create a unit and never change it: no update route, no
     * delete route, no Livewire action, while `units` carries both `is_active` and `deleted_at`.
     *
     * ⚠️ WHICH FIELDS, AND WHY ONLY THESE. `code`, `name` and `max_occupancy` are editable because none of
     * them can reach a stay that has already been sold: 🔬 `reservation_units` snapshots `price_minor` at
     * booking, and a reservation references the unit by ID, so renaming or recoding it cannot reprice or
     * re-point anything. `max_occupancy` does not enter the availability count either — that counts UNITS.
     *
     * ⚠️ WHAT IS DELIBERATELY NOT EDITABLE. `room_type_id` is refused by omission: moving a unit between
     * room types would move its capacity between availability pools and change what it was sold as. That is
     * a different operation with a different blast radius, and offering it here would be the "control that
     * implies more than it does" shape this product keeps removing. `owner_id` likewise reaches the owner
     * ledger's attribution and is not this screen's to change.
     *
     * ⚠️ `code` IS UNIQUE PER PROPERTY at the database level, so the rule is scoped to this unit's property
     * and ignores itself — without that, saving a unit unchanged would fail its own uniqueness check.
     */
    public function updateUnit(Request $request, AuditEventRecorder $audit, string $unit): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $model = $this->accessibleUnit($unit);   // property-scoped → another property's id 404s

        $data = $request->validate([
            'code' => ['required', 'string', 'max:60',
                Rule::unique('units', 'code')->where('property_id', $model->property_id)->ignore($model->getKey())],
            'name' => ['nullable', 'string', 'max:255'],
            'max_occupancy' => ['nullable', 'integer', 'min:1', 'max:30'],
        ], ['code.unique' => __('php/http/controllers/operator/inventory_action_controller.duplicate_code')]);

        // ⚠️ CAPTURED BEFORE THE WRITE. A unit's previous name and code are cheap to record, unlike a rate's
        // previous price — Phase 11 found 11 of 11 rate sites passing a null `before`, and that is why an
        // undo could not be built there. There is no excuse for a null here.
        $before = [
            'code' => (string) $model->code,
            'name' => $model->name,
            'max_occupancy' => (int) $model->max_occupancy,
        ];

        $model->update([
            'code' => $data['code'],
            'name' => $data['name'] ?? null,
            'max_occupancy' => $data['max_occupancy'] ?? $model->max_occupancy,
        ]);

        $after = [
            'code' => (string) $model->code,
            'name' => $model->name,
            'max_occupancy' => (int) $model->max_occupancy,
        ];

        // ⚠️ PII-SAFE: identifiers and states only. Operators can read audit rows (four surfaces render them),
        // so this carries no guest or contact data — a unit's code and occupancy are neither.
        $audit->record('unit.updated', $model, $before, $after);

        return $this->listReturn($request, redirect()->to(route('app.units')))
            ->with('units_notice', __('php/http/controllers/operator/inventory_action_controller.unit_updated', ['code' => $model->code]));
    }

    /**
     * TAKE A UNIT OUT OF SERVICE, OR PUT IT BACK (F-6).
     *
     * ⚠️ THIS REUSES THE MECHANISM THAT ALREADY EXISTED rather than writing a second one. The owner realm has
     * paused and resumed units since Wave C (#69) through {@see OwnerUnitStatusService}, which sets
     * `is_active`, RECOMPUTES the room type's availability through the certified AvailabilityService, and
     * audits the change. The operator simply had no entrance to it. A second `is_active` writer would be the
     * drift this codebase keeps removing (§N.8f) — and it would have to re-derive the recompute window.
     *
     * ⚠️ DEACTIVATE IS NOT DELETE, AND THE SCREEN SAYS SO. Capacity is removed so NEW bookings are refused;
     * existing reservations are untouched (append-only #7). Nothing is destroyed and it reverses exactly.
     *
     * ⚠️ A UNIT WITH FUTURE RESERVATIONS IS NOT REFUSED, which follows the answer the product already gave
     * for the owner's pause rather than inventing a second one. The confirmation states it plainly instead.
     * Whether an operator should be BLOCKED in that case is a founder ruling, not this pass's to take.
     */
    public function setUnitActive(Request $request, OwnerUnitStatusService $status, string $unit): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $model = $this->accessibleUnit($unit);
        $active = $request->boolean('active');
        $actorId = $request->user()?->getAuthIdentifier();

        if ($active) {
            $status->reactivateByOperator($model, $actorId !== null ? (string) $actorId : null);
        } else {
            try {
                $status->deactivateByOperator($model, $actorId !== null ? (string) $actorId : null);
            } catch (InventoryOversoldException $e) {
                // ⚠️ D-VY03 — nothing was paused: the figures, and what to do
                return $this->listReturn($request, redirect()->to(route('app.units')))
                    ->with('units_error', $this->oversellSentence('unit_pause_oversells', (string) $model->code, $e->nights, $e->firstNight));
            }
        }

        return $this->listReturn($request, redirect()->to(route('app.units')))->with('units_notice', $active
            ? __('php/http/controllers/operator/inventory_action_controller.unit_resumed', ['code' => $model->code])
            : __('php/http/controllers/operator/inventory_action_controller.unit_paused', ['code' => $model->code]));
    }

    /**
     * PAUSE OR RESUME SEVERAL UNITS AT ONCE (2026-09-30, the Units page's select mode) — through the SAME
     * {@see OwnerUnitStatusService} the single action uses ({@see OwnerUnitStatusService::setManyByOperator()}): every unit
     * gets its own audit row, each affected room type its availability recompute ONCE, all in one transaction; nothing here
     * writes `is_active` itself. Gated `can:units.manage` on the route (#30), refused in a paused workspace, and every id
     * is resolved inside the actor's accessible properties (a unit elsewhere is never touched — not found, not merely
     * hidden). A unit already in the asked-for state is counted and left alone, and the notice says so rather than
     * claiming it.
     */
    public function bulkSetActive(Request $request, OwnerUnitStatusService $status): RedirectResponse
    {
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $data = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1', 'max:500'],
            'unit_ids.*' => ['string'],
            'active' => ['required', 'boolean'],
        ]);

        $active = $request->boolean('active');
        $actorId = $request->user()?->getAuthIdentifier();
        $readIds = app(PropertyContext::class)->readIds();
        $units = Unit::query()
            ->when($readIds !== [], fn ($q) => $q->whereIn('property_id', $readIds))
            ->whereIn('id', $data['unit_ids'])
            ->get();

        try {
            ['changed' => $done, 'already' => $already] = $status->setManyByOperator($units, $active, $actorId !== null ? (string) $actorId : null);
        } catch (InventoryOversoldException $e) {
            // ⚠️ D-VY03 — ALL OR NOTHING: none of the selection was paused; the unit that would oversell is named
            return $this->listReturn($request, redirect()->to(route('app.units')))
                ->with('units_error', $this->oversellSentence('unit_pause_oversells', (string) $e->unitCode, $e->nights, $e->firstNight));
        }

        $notice = match (true) {
            $active && $already > 0 => trans_choice('php/http/controllers/operator/inventory_action_controller.bulk_resumed_some_already', $done, ['count' => $done, 'skipped' => $already]),
            $active => trans_choice('php/http/controllers/operator/inventory_action_controller.bulk_resumed', $done, ['count' => $done]),
            $already > 0 => trans_choice('php/http/controllers/operator/inventory_action_controller.bulk_paused_some_already', $done, ['count' => $done, 'skipped' => $already]),
            default => trans_choice('php/http/controllers/operator/inventory_action_controller.bulk_paused', $done, ['count' => $done]),
        };

        return $this->listReturn($request, redirect()->to(route('app.units')))
            ->with('units_notice', $notice);
    }

    /**
     * EDIT A RATE PLAN — F-6's sibling, recorded in the same phase and confirmed while FIX 10 closed units.
     *
     * ⚠️⚠️ A UNIT IS A ROOM; A RATE PLAN IS A PRICE. 🔬 929 `rate_calendar` rows are keyed by plan, the
     * storefront quotes a stranger from them, and seasons apply through them. So the editable set here is
     * NARROWER than a unit's, and everything excluded is excluded for a measured reason:
     *
     *   · `currency` — REFUSED. {@see storeRatePlan()} already takes it from the PROPERTY and never the
     *     request, because `priceOver()` sums `rate_calendar.price_minor` WITHOUT re-checking currency.
     *     Editing it would silently reinterpret every existing minor-unit amount on this plan.
     *   · `room_type_id` — REFUSED. It rebinds the plan to different inventory while its rate rows stay,
     *     so nights priced for one room type would be quoted for another.
     *   · `derived_from_rate_plan_id` / `adjustment` — REFUSED. These are a derived plan's pricing BASIS;
     *     changing them reprices every night the plan quotes.
     *   · `is_refundable` / `cancellation_policy` — REFUSED. A stay was SOLD under these terms. Changing
     *     them would retroactively alter what a guest agreed to, which is not an edit, it is a rewrite.
     *
     * ⚠️ SO ONLY `name` AND `code` MOVE — the two fields that identify the plan to staff and change nothing
     * about what it charges. 🔬 A sold stay is unreachable either way: `reservation_units` snapshots
     * `price_minor` at booking and references the plan by ID.
     */
    public function updateRatePlan(Request $request, AuditEventRecorder $audit, string $ratePlan): RedirectResponse
    {
        if ($guard = $this->readOnly('rates', $request)) {
            return $guard;
        }

        $model = app(RateScope::class)->ratePlan($ratePlan);   // DEC-l (2026-09-30) — inside the person's properties

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:60',
                Rule::unique('rate_plans', 'code')->where('room_type_id', $model->room_type_id)->ignore($model->getKey())],
        ]);

        $before = ['name' => (string) $model->name, 'code' => $model->code];

        $model->update(['name' => $data['name'], 'code' => $data['code'] ?? $model->code]);

        // PII-safe: a plan's name and code are neither guest nor contact data.
        $audit->record('rate_plan.updated', $model, $before, ['name' => (string) $model->name, 'code' => $model->code]);

        return RatesListParams::redirect($request)->with('rates_notice', __('php/http/controllers/operator/inventory_action_controller.rate_plan_updated', ['name' => $model->name]));
    }

    /**
     * TAKE A RATE PLAN OFF SALE, OR PUT IT BACK.
     *
     * ⚠️ THE COLUMN ALREADY EXISTED AND WAS ALREADY READ — 🔬 `is_active` is filtered by the storefront's
     * offer loop, the booking engine, the availability read and the rates grid — but NOTHING EVER WROTE IT
     * outside creation. So this is a latent capability with no entrance, not a new concept.
     *
     * ⚠️⚠️ AND IT IS REFUSED FOR THE LAST ACTIVE PLAN, which is the one case that costs money silently.
     * {@see storeRatePlan()} records why: with no active plan `cheapestRatePlan()` finds nothing and "the
     * room type is silently unsellable". An operator taking the last plan off sale would remove a room type
     * from sale without being told. ⚠️ Refusing is the loud error; permitting is the silent one, and this
     * project's rule is that the fail-safe direction is set by which error is silent.
     *
     * ⚠️ NO PRICES ARE TOUCHED. `rate_calendar` is not written here; the plan simply stops being offered.
     */
    public function setRatePlanActive(Request $request, AuditEventRecorder $audit, string $ratePlan): RedirectResponse
    {
        if ($guard = $this->readOnly('rates', $request)) {
            return $guard;
        }

        $model = app(RateScope::class)->ratePlan($ratePlan);   // DEC-l (2026-09-30) — inside the person's properties
        $active = $request->boolean('active');

        if (! $active) {
            $otherActive = RatePlan::query()
                ->where('room_type_id', $model->room_type_id)
                ->where('is_active', true)
                ->whereKeyNot($model->getKey())
                ->count();

            if ($otherActive === 0) {
                return RatesListParams::redirect($request)->with('rates_error',
                    __('php/http/controllers/operator/inventory_action_controller.last_plan_on_sale', ['name' => $model->name]));
            }
        }

        if ((bool) $model->is_active === $active) {
            return RatesListParams::redirect($request)->with('rates_notice', $active
                ? __('php/http/controllers/operator/inventory_action_controller.rate_plan_already_on_sale', ['name' => $model->name])
                : __('php/http/controllers/operator/inventory_action_controller.rate_plan_already_off_sale', ['name' => $model->name]));
        }

        $model->update(['is_active' => $active]);

        $audit->record($active ? 'rate_plan.activated' : 'rate_plan.deactivated', $model,
            ['is_active' => ! $active], ['is_active' => $active]);

        return RatesListParams::redirect($request)->with('rates_notice', $active
            ? __('php/http/controllers/operator/inventory_action_controller.rate_plan_back_on_sale', ['name' => $model->name])
            : __('php/http/controllers/operator/inventory_action_controller.rate_plan_off_sale', ['name' => $model->name]));
    }

    /** ⚠️ D-VY03 (2026-11-25) — "Unit X can't be paused/deleted — without it, N nights would have more bookings than rooms, from DATE." */
    private function oversellSentence(string $key, string $code, int $nights, ?string $firstNight): string
    {
        return trans_choice('php/http/controllers/operator/inventory_action_controller.'.$key, $nights, [
            'code' => $code,
            'count' => $nights,
            'date' => $firstNight !== null ? CarbonImmutable::parse($firstNight)->translatedFormat(LocalDate::pattern('j M Y')) : '',
        ]);
    }

    /**
     * The property these actions create against.
     *
     * ⚠️ RESOLVED FROM THE ACTOR'S OWN SCOPE, in this order: the explicitly selected property context, then
     * an explicit tenant-scoped id, then — when the organisation has exactly one property — that one. A
     * signup tenant is always in the last case. ⚠️ If the org has several and none is selected, the request
     * is refused rather than guessed at: silently creating inventory on an arbitrary property is the
     * `->first()` defect Phase 6a existed to remove.
     *
     * ⚠️⚠️ 2026-10-05 — "ALL PROPERTIES" WAS EXACTLY THAT DEFECT. {@see PropertyContext::id()} answers the FIRST accessible
     * property when "All properties" is selected, so a room type added from that view went to whichever property sorted
     * first, without a word. Under "All" with more than one property, the form now names the property (the Add room type
     * dialog asks), it must be one the person works in, and none chosen is refused, never guessed.
     */
    private function resolveProperty(Request $request): Property
    {
        $context = app(PropertyContext::class);
        if ($context->active() && $context->isAll() && count($context->accessibleIds()) > 1) {
            $chosen = $request->input('property_id');
            if (! is_string($chosen) || ! in_array($chosen, $context->accessibleIds(), true)) {
                throw ValidationException::withMessages(['property_id' => __('php/http/controllers/operator/inventory_action_controller.choose_room_type_property')]);
            }

            return Property::query()->findOrFail($chosen);
        }

        $selected = $context->id();

        if (is_string($selected) && $selected !== '') {
            return Property::query()->findOrFail($selected);
        }

        $requested = $request->input('property_id');

        if (is_string($requested) && $requested !== '') {
            return Property::query()->findOrFail($requested);
        }

        $properties = Property::query()->limit(2)->get();

        abort_unless($properties->count() === 1, 422,
            __('php/http/controllers/operator/inventory_action_controller.choose_property'));

        return $properties->first();
    }

    /**
     * CLUSTER E — write a unit's ARRIVAL INFO (door code · wifi · notes), the twelfth seeder-only entity.
     *
     * ⚠️ Until this existed, every reference to these columns in the application was a READ: the guest
     * arrival screen, the pre-arrival email and the arrival PDF all displayed data only the demo seeder
     * could ever have written. Invariant #33 was gating the release of something no operator could enter.
     *
     * ⚠️ THE UNIT IS RESOLVED INSIDE THE ACTOR'S ACCESSIBLE PROPERTIES, not merely their organisation —
     * which is exactly what cluster J made meaningful. Before J nobody had a `property_user` row, so
     * "accessible" was always the whole org and this distinction would have been decorative; now a staff
     * member scoped to one property cannot set the door codes of another. A unit outside that set is not
     * found — never merely hidden.
     *
     * ⚠️ Gated `units.manage` on the route (#30). The audit lives in the SERVICE, as every other event does.
     */
    public function updateArrivalInfo(Request $request, string $unit, ArrivalInfoService $arrival): RedirectResponse
    {
        // ⚠️ 2026-10-05 — the one unit write with no pause guard: a paused workspace could still change door codes and
        // wifi while every other unit write was refused. Reading them back (the audited reveal) stays allowed — it is a read.
        if ($guard = $this->readOnly('units', $request)) {
            return $guard;
        }

        $target = $this->accessibleUnit($unit);

        $validated = $request->validate([
            'door_code' => ['nullable', 'string', 'max:64'],
            'wifi_ssid' => ['nullable', 'string', 'max:64'],
            'wifi_password' => ['nullable', 'string', 'max:128'],
            'arrival_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $changed = $arrival->update($target, $validated);

        return $this->listReturn($request, redirect()->to(route('app.units')))->with('units_notice', $changed === []
            ? __('php/http/controllers/operator/inventory_action_controller.arrival_nothing_changed')
            : __('php/http/controllers/operator/inventory_action_controller.arrival_updated', ['unit' => $target->name ?? $target->code]));
    }

    /**
     * CLUSTER E — reveal one unit's stored arrival secrets, on purpose and on the record.
     *
     * ⚠️ WHY A SEPARATE ACTION. The editor deliberately never renders a stored door code back into the
     * page: doing so would place a credential to a physical space into every response, browser cache and
     * screenshot of the units screen, for everyone holding `units.manage`. Reading one is instead an
     * explicit act that writes an audit row — the property that matters if a guest is later let in wrongly.
     */
    public function revealArrivalInfo(Request $request, string $unit, ArrivalInfoService $arrival): RedirectResponse
    {
        $target = $this->accessibleUnit($unit);

        return $this->listReturn($request, redirect()->to(route('app.units')))
            ->with('arrival_reveal', ['unit' => (string) $target->getKey()] + $arrival->reveal($target));
    }

    /**
     * A unit the CURRENT ACTOR may work in — tenant-scoped by the model, then narrowed to the properties
     * their `property_user` scope allows. ⚠️ Resolved from the actor's own context, never from the posted
     * id alone (the operator-realm analogue of #28).
     */
    private function accessibleUnit(string $unitId): Unit
    {
        $ids = app(PropertyContext::class)->readIds();

        return Unit::query()
            ->when($ids !== [], fn ($q) => $q->whereIn('property_id', $ids))
            ->findOrFail($unitId);
    }

    /** A room type the CURRENT ACTOR may add to — the same rule as {@see accessibleUnit()} (DEC-k, 2026-09-30). */
    private function accessibleRoomType(string $roomTypeId): RoomType
    {
        $ids = app(PropertyContext::class)->readIds();

        return RoomType::query()
            ->when($ids !== [], fn ($q) => $q->whereIn('property_id', $ids))
            ->findOrFail($roomTypeId);
    }

    /**
     * The codes typed ({@see UnitCodes}), refused in one sentence when the list is malformed or any code is already used in
     * the property. ⚠️ A soft-deleted unit still holds its code — the unique index (property, code) counts it — so the
     * check does too, or the database would answer with a 500 instead of this sentence.
     *
     * @return list<string>
     */
    private function codesOrFail(string $typed, string $propertyId, string $field): array
    {
        $parsed = UnitCodes::parse($typed);
        if ($parsed['error'] !== null) {
            throw ValidationException::withMessages([$field => $parsed['error']]);
        }

        $taken = Unit::withTrashed()->where('property_id', $propertyId)->whereIn('code', $parsed['codes'])
            ->orderBy('code')->pluck('code')->map(fn ($c): string => (string) $c)->all();
        if ($taken !== []) {
            throw ValidationException::withMessages([$field => count($taken) === 1
                ? __('php/http/controllers/operator/inventory_action_controller.unit_code_taken', ['code' => $taken[0]])
                : __('php/http/controllers/operator/inventory_action_controller.unit_codes_taken', ['codes' => UnitCodes::summary($taken)])]);
        }

        return $parsed['codes'];
    }

    /**
     * The database's own answer to a code it counts as already used, as a sentence (2026-10-05, the review). {@see codesOrFail()}
     * compares codes the way PHP does — case only — but the column's collation also ignores ACCENTS ("Cafe" = "Café"), and a
     * code added elsewhere between the check and the insert reaches the unique index too. Either ended in a server error page;
     * the transaction rolls everything back (a room type added with its units included), and the person is told why.
     * ⚠️ ONLY THAT INDEX (the second review): the save also rebuilds availability, whose own unique index (room type, date) can
     * collide in a race — that is not a code problem, so any other index is rethrown, never relabelled.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function sameCodeRefused(string $field, callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $e) {
            if ($e->index !== self::UNIT_CODE_INDEX) {
                throw $e;
            }

            throw ValidationException::withMessages([$field => __('php/http/controllers/operator/inventory_action_controller.code_taken_ignoring_accents')]);
        }
    }

    /**
     * Write the units and materialise their availability — called inside the caller's transaction.
     *
     * ⚠️⚠️ WITHOUT THE RECOMPUTE THE ROOM TYPE STAYS UNSELLABLE, AND SILENTLY SO. `search()` calls `minAvailable()`, which
     * reads `availability` rows and treats a MISSING row as zero — so a unit with no materialised availability is inventory
     * the storefront will never offer. This is the same recompute `OwnerUnitRequestService::approve()` performs after
     * creating a unit; reused, not reinvented. Once per add, however many units it adds.
     *
     * @param  list<string>  $codes
     */
    private function createUnits(RoomType $roomType, array $codes, ?string $name, ?int $maxOccupancy, AvailabilityService $availability): void
    {
        foreach ($codes as $code) {
            Unit::create([
                'property_id' => $roomType->property_id,
                'room_type_id' => $roomType->getKey(),
                'code' => $code,
                'name' => $name ?? $code,
                'unit_kind' => self::UNIT_KIND[(string) $roomType->kind],
                'max_occupancy' => $maxOccupancy ?? (int) ($roomType->max_adults + $roomType->max_children),
                'housekeeping_status' => 'clean',
                'condition_status' => 'in_service',
                'is_active' => true,
            ]);
        }

        $availability->recompute(
            (string) $roomType->getKey(),
            CarbonImmutable::today()->toDateString(),
            CarbonImmutable::today()->addDays(self::AVAILABILITY_HORIZON_DAYS)->toDateString(),
        );
    }

    /**
     * Back to the Units page as the operator had it, when the action was started there (`return=list`) — the address is
     * REBUILT from the page's own allow-listed settings ({@see UnitListParams::returnUrl()}), never taken from the request
     * as a URL. Anything else keeps its old destination.
     */
    private function listReturn(Request $request, RedirectResponse $default): RedirectResponse
    {
        return $request->input('return') === 'list'
            ? redirect()->to(UnitListParams::returnUrl($request->input('return_query')))
            : $default;
    }

    /** A stable, human-ish code that is unique within its parent. Mirrors PropertyController::uniqueSlug. */
    private function uniqueCode(Builder $scope, string $from, string $prefix): string
    {
        $base = Str::upper(Str::substr(Str::slug($from, ''), 0, 8)) ?: $prefix;
        $code = $base;
        $n = 2;

        while ((clone $scope)->where('code', $code)->exists()) {
            $code = Str::substr($base, 0, 6).$n;
            $n++;
        }

        return $code;
    }

    /** The workspace pause guard, in PropertyController's shape. */
    private function readOnly(string $surface, ?Request $request = null): ?RedirectResponse
    {
        $workspace = app(OperatorWorkspace::class);

        if (! $workspace->isReadOnly()) {
            return null;
        }

        $back = match (true) {
            $surface === 'rates' && $request !== null => RatesListParams::redirect($request),
            $surface === 'units' && $request !== null => $this->listReturn($request, redirect()->route('app.units')),
            default => redirect()->route($surface === 'rates' ? 'app.rates' : 'app.units'),
        };

        // ⚠️ 2026-09-30 — the rate-plan writes said "adding inventory is read-only" (they add no inventory), and with no
        //    resume date on record the sentence ended "until ." — both fixed: each surface names what is paused, and an
        //    unknown date says so rather than printing nothing. 2026-10-05 — the unit writes now edit and delete too.
        $until = $workspace->resumeLabel();
        $dated = $until !== null && $until !== '';

        return $back->with($surface.'_error', match (true) {
            $surface === 'rates' && $dated => __('php/http/controllers/operator/inventory_action_controller.paused_rates_until', ['date' => $until]),
            $surface === 'rates' => __('php/http/controllers/operator/inventory_action_controller.paused_rates'),
            $dated => __('php/http/controllers/operator/inventory_action_controller.paused_units_until', ['date' => $until]),
            default => __('php/http/controllers/operator/inventory_action_controller.paused_units'),
        });
    }
}
