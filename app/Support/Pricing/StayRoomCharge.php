<?php

declare(strict_types=1);

namespace App\Support\Pricing;

use App\Services\UnitAvailabilityService;
use App\Support\Money\MoneyFormatter;
use App\Support\Money\MoneyInput;

/**
 * THE ROOM CHARGE OF A NEW OPERATOR BOOKING — one definition, read by the booking write and by both places that show the
 * price before it: the Calendar's New reservation dialog and the New reservation page (2026-12-07, the founder: "all existing
 * rates configured in Rates & Availability are automatically retrieved and displayed when clicking Check rack", and "an
 * editable price field … exclusively to the individual reservation").
 *
 *   • {@see rack()} — what the stay costs from Rates & Availability: the room type's main plan (or a chosen real plan) priced
 *     over the stay by {@see UnitAvailabilityService::availableRoomTypes()}, displaced by the unit's own price where one is set
 *     ({@see NightlyRate::stayTotalForUnit()}). ⚠️ These are the lines `ReservationCreateController::store()` charged with
 *     before; they moved here unchanged so the screens cannot show one figure while the write charges another.
 *   • {@see nights()} — the same charge night by night ({@see NightlyRate::forStay()}): what a person reads as "a night".
 *   • {@see nightly()} / {@see overrideTotal()} — a nightly price typed for ONE booking: one price on every night of the stay.
 *     ⚠️ It is never written to `rate_calendar`, `unit_rate_overrides`, a season or a plan — it lives only in that booking's
 *     line and folio, and in the audit row createBooking() writes for it.
 */
final class StayRoomCharge
{
    /** A nightly price typed for one booking cannot exceed this (minor units) — €1,000,000.00, the Rates write's own bound. */
    public const MAX_NIGHTLY_MINOR = 100_000_000;

    /**
     * The rack charge of a stay on one unit.
     *
     * @param  array<string, mixed>  $offered  one PRICED room type from {@see UnitAvailabilityService::availableRoomTypes()}
     * @param  string  $chosenPlanId  a plan the person chose — honoured only when it is one of the room type's priced plans
     * @param  bool|null  $ownPriceInStay  FALSE when the caller already knows, from one query over every unit, that this unit has no
     *                                     price of its own in the stay — the plan's figure then stands without a query per unit (the
     *                                     Calendar dialog lists every free unit). NULL: look.
     * @return array{rate_plan_id: string, total_minor: int}
     */
    public static function rack(array $offered, string $unitId, string $checkIn, string $checkOut, string $chosenPlanId = '', ?bool $ownPriceInStay = null): array
    {
        $chosen = null;
        foreach ((array) ($offered['plans'] ?? []) as $plan) {
            if ($chosenPlanId !== '' && is_array($plan) && (string) $plan['id'] === $chosenPlanId) {
                $chosen = $plan;
                break;
            }
        }
        $planId = $chosen !== null ? (string) $chosen['id'] : (string) $offered['rate_plan_id'];
        $total = $chosen !== null ? (int) $chosen['price_minor'] : (int) $offered['price_minor'];

        // ⚠️ D18-5 — the unit's OWN price, where one exists in the stay; NULL keeps the plan's figure byte for byte
        $own = $ownPriceInStay === false ? null : NightlyRate::stayTotalForUnit($planId, $unitId, $checkIn, $checkOut);

        return ['rate_plan_id' => $planId, 'total_minor' => $own ?? $total];
    }

    /**
     * The rack charge night by night — the unit's own price where it has one, else the plan's.
     *
     * @return array<string, int|null> Y-m-d => minor units (NULL: no price that night)
     */
    public static function nights(string $planId, ?string $unitId, string $checkIn, string $checkOut): array
    {
        return NightlyRate::forStay($planId, $unitId, $checkIn, $checkOut);
    }

    /**
     * What a person reads about a stay's nights: the lowest and the highest price, and the one price when every night agrees.
     *
     * @param  array<string, int|null>  $nights  from {@see nights()}
     * @return array{low: int, high: int, uniform: int|null}|null NULL when any night has no price (nothing is claimed)
     */
    public static function spread(array $nights): ?array
    {
        if ($nights === [] || in_array(null, $nights, true)) {
            return null;
        }
        /** @var list<int> $prices */
        $prices = array_values($nights);
        $low = min($prices);
        $high = max($prices);

        return ['low' => $low, 'high' => $high, 'uniform' => $low === $high ? $low : null];
    }

    /**
     * "€120.00 a night", or "€100.00–€150.00 a night" when the nights differ (a weekend uplift, a season) — the New reservation
     * page's own words, so both booking screens say it alike.
     *
     * @param  array{low: int, high: int, uniform: int|null}  $spread  from {@see spread()}
     */
    public static function label(array $spread, string $currency): string
    {
        return $spread['uniform'] !== null
            ? __('php/livewire/operator/new_reservation.a_night', ['amount' => MoneyFormatter::display($spread['uniform'], $currency)])
            : __('php/livewire/operator/new_reservation.a_night_range', ['low' => MoneyFormatter::display($spread['low'], $currency), 'high' => MoneyFormatter::display($spread['high'], $currency)]);
    }

    /** A nightly price typed for one booking, in minor units — NULL when it is not a positive amount within the bound. */
    public static function nightly(string $typed): ?int
    {
        return MoneyInput::toMinor($typed, self::MAX_NIGHTLY_MINOR);
    }

    /** The room charge of a booking at one nightly price: that price on every night. */
    public static function overrideTotal(int $nightlyMinor, int $nights): int
    {
        return $nightlyMinor * $nights;
    }

    /** A price as a typing field starts with — "120.00": one dot, two decimals, read back the same in every language. */
    public static function input(int $minor): string
    {
        return sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }
}
