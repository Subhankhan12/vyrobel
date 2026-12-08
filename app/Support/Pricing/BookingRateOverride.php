<?php

declare(strict_types=1);

namespace App\Support\Pricing;

use App\Livewire\Owner\OwnerBookingDetail;
use App\Models\AuditEvent;
use App\Models\Reservation;
use App\Services\AssignmentService;
use App\Support\Tenancy\TenantContext;

/**
 * A NIGHTLY PRICE TYPED FOR ONE BOOKING, READ BACK — the one reader of the facts, so every page that says "this booking was made
 * at a special rate" says it from the same record (2026-12-08, the founder: "Yes, on their booking" — the owner's booking page;
 * the operator side may reuse it).
 *
 * ⚠️ WHAT IT READS, AND WHY THAT RECORD. A booking-only price is an ACT, never a state stored where a rate is read from
 *    ({@see AssignmentService::createBooking()}): it lives in the line's price and in two records — an `audit_events` row
 *    (`reservation.rate_overridden`) written INSIDE the booking's transaction, and a `domain_events` row written after the commit.
 *    Only the audit row is guaranteed to exist whenever the booking does (a booking is never committed without it; the event
 *    comes later and a process that dies between the two leaves the booking without it). Both tables are never pruned
 *    (RetentionPolicy). So this reads the audit row, and only it — reading both would state one price twice.
 *
 * ⚠️ SCOPED THREE WAYS. `audit_events` carries no tenant global scope (the log outlives a tenant), so the reader scopes itself:
 *    the CURRENT tenant context, which must be the reservation's own organisation (no context, a super-admin context or another
 *    organisation's → nothing, never an unscoped read); that organisation's rows only; and THIS reservation's rows only.
 *
 * ⚠️ AMOUNTS ONLY. The row names who typed the price (`actor_id`); nothing here reads it, and what is returned carries no actor
 *    and nothing about the guest (#28). A record whose figures do not agree with each other (a price × nights that is not the
 *    stay's charge) is skipped: no figure is stated that the record does not support.
 *
 * ⚠️ THE USUAL PRICE. `rack_minor` is what the stay would have cost from Rates & Availability, IN TOTAL for those nights — the
 *    nights can differ (weekend uplift, seasons), so no usual NIGHTLY rate exists to state. A booking-only price on nights that
 *    have no price in Rates leaves no `rack_minor` in the record: `usual_minor` is then null, and no usual price is claimed.
 */
final class BookingRateOverride
{
    /** The audit action {@see AssignmentService::createBooking()} records a booking-only price under. */
    public const ACTION = 'reservation.rate_overridden';

    /**
     * Every booking-only price the reservation was made at — one per line that had one, in the order they were recorded.
     *
     * @return list<array{unit_id: string|null, nights: int, nightly_minor: int, applied_minor: int, usual_minor: int|null, currency: string}>
     */
    public static function forReservation(Reservation $reservation): array
    {
        $organizationId = (string) $reservation->organization_id;
        $context = app(TenantContext::class)->id();
        if ($context === null || $context !== $organizationId) {
            return [];
        }

        $rows = AuditEvent::query()
            ->where('organization_id', $organizationId)
            ->where('subject_type', $reservation->getMorphClass())
            ->where('subject_id', (string) $reservation->getKey())
            ->where('action', self::ACTION)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['after']);

        $facts = [];
        foreach ($rows as $row) {
            $fact = self::fact(is_array($row->after) ? $row->after : [], (string) $reservation->currency);
            if ($fact !== null) {
                $facts[] = $fact;
            }
        }

        return $facts;
    }

    /**
     * Only the booking-only prices of lines on these units — for a viewer who may see some units and not others (an owner sees
     * their own unit's facts, never another owner's in the same booking). A record that names no unit names none of them.
     *
     * The caller decides which units are the viewer's ({@see OwnerBookingDetail} passes the owner's own lines'
     * units, after its owner boundary) — this never widens that set.
     *
     * @param  list<string>  $unitIds
     * @return list<array{unit_id: string|null, nights: int, nightly_minor: int, applied_minor: int, usual_minor: int|null, currency: string}>
     */
    public static function forUnits(Reservation $reservation, array $unitIds): array
    {
        return array_values(array_filter(
            self::forReservation($reservation),
            static fn (array $fact): bool => $fact['unit_id'] !== null && in_array($fact['unit_id'], $unitIds, true),
        ));
    }

    /**
     * One record's facts, or null when its figures do not hold together.
     *
     * @param  array<array-key, mixed>  $record
     * @return array{unit_id: string|null, nights: int, nightly_minor: int, applied_minor: int, usual_minor: int|null, currency: string}|null
     */
    private static function fact(array $record, string $bookingCurrency): ?array
    {
        $nights = $record['nights'] ?? null;
        $nightly = $record['nightly_minor'] ?? null;
        $applied = $record['applied_minor'] ?? null;
        if (! is_int($nights) || $nights < 1 || ! is_int($nightly) || $nightly <= 0 || $applied !== $nightly * $nights) {
            return null;
        }

        $usual = $record['rack_minor'] ?? null;
        $unitId = $record['unit_id'] ?? null;
        $currency = $record['currency'] ?? null;

        return [
            'unit_id' => is_string($unitId) && $unitId !== '' ? $unitId : null,
            'nights' => $nights,
            'nightly_minor' => $nightly,
            'applied_minor' => $applied,
            'usual_minor' => is_int($usual) && $usual >= 0 ? $usual : null,
            'currency' => is_string($currency) && $currency !== '' ? $currency : $bookingCurrency,
        ];
    }
}
