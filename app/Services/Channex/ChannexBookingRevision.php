<?php

declare(strict_types=1);

namespace App\Services\Channex;

use App\Services\BookingImportService;
use InvalidArgumentException;

/**
 * Release 2 · C — one Channex BOOKING REVISION (GET /booking_revisions/{id}, docs.channex.io) turned into the shape
 * {@see BookingImportService} takes. The import service is unchanged: its rulings (terminal and in-progress bookings, a suspended
 * organisation's channel bookings — F-52) apply to Channex bookings exactly as they did to the simulated ones.
 *
 *   booking_id              → ota_reservation_id   (stable across a booking's revisions — what makes an import idempotent)
 *   ota_name                → ota_name             ("BookingCom" / "BDC" → "Booking.com" …)
 *   ota_reservation_code    → ota_code             (the number the guest quotes)
 *   amount / ota_commission → total_minor / ota_commission_minor (decimal strings → integer minor units, exactly)
 *   customer.name / surname / mail / phone → the guest (matched per booking, so a modification keeps the same guest)
 *   rooms[]                 → one line per room (room_type_id / rate_plan_id are CHANNEX ids, mapped by the mapping guard)
 *   status                  → new | modified | cancelled
 *
 * ⚠️ MONEY: amounts arrive as decimal strings ("200.00"). They are parsed as text — never through a float — on the codebase's
 * two-decimal basis; anything else (three decimals, a sign, letters) is REFUSED, never rounded into a different figure.
 */
final class ChannexBookingRevision
{
    public const STATUSES = ['new', 'modified', 'cancelled'];

    private const OTA_NAMES = [
        'bookingcom' => 'Booking.com', 'booking.com' => 'Booking.com', 'bdc' => 'Booking.com',
        'airbnb' => 'Airbnb', 'abb' => 'Airbnb',
        'expedia' => 'Expedia', 'exp' => 'Expedia',
        'vrbo' => 'Vrbo', 'vrb' => 'Vrbo',
    ];

    /**
     * @param  array<string, mixed>  $revision
     * @return 'new'|'modified'|'cancelled'
     */
    public static function status(array $revision): string
    {
        return match (is_string($revision['status'] ?? null) ? strtolower($revision['status']) : '') {
            'new' => 'new',
            'modified' => 'modified',
            'cancelled' => 'cancelled',
            default => throw new InvalidArgumentException('Channex booking revision has no known status.'),
        };
    }

    /**
     * @param  array<string, mixed>  $revision  the revision's attributes (and its `id`)
     * @return array<string, mixed> the import service's booking shape
     */
    public static function toBooking(array $revision, string $fallbackCurrency): array
    {
        $bookingId = $revision['booking_id'] ?? null;
        if (! is_string($bookingId) || $bookingId === '') {
            throw new InvalidArgumentException('Channex booking revision has no booking_id.');
        }

        $currency = is_string($revision['currency'] ?? null) && preg_match('/^[A-Z]{3}$/', $revision['currency']) === 1
            ? $revision['currency'] : $fallbackCurrency;

        $customer = is_array($revision['customer'] ?? null) ? $revision['customer'] : [];
        $booking = [
            'ota_reservation_id' => $bookingId,
            'currency' => $currency,
            'total_minor' => self::minor($revision['amount'] ?? null) ?? 0,
            'customer' => [
                // ⚠️ Channex gives a booking's guest no id of its own; the BOOKING is the identity, so every revision of one booking
                //    finds the same guest instead of making a new one each time (which would also re-point the lead guest).
                'ota_guest_id' => 'channex-booking:'.$bookingId,
                'first_name' => self::text($customer['name'] ?? null, 100) ?? 'OTA',
                'last_name' => self::text($customer['surname'] ?? null, 100) ?? 'Guest',
                'email' => self::text($customer['mail'] ?? null, 190),
                'phone' => self::text($customer['phone'] ?? null, 40),
            ],
            'rooms' => [],
        ];

        $otaName = self::otaName($revision['ota_name'] ?? null);
        if ($otaName !== null) {
            $booking['ota_name'] = $otaName;
        }
        $code = self::text($revision['ota_reservation_code'] ?? null, 100);
        if ($code !== null) {
            $booking['ota_code'] = $code;
        }
        $commission = self::minor($revision['ota_commission'] ?? null);
        if ($commission !== null) {
            $booking['ota_commission_minor'] = $commission;
        }

        foreach (is_array($revision['rooms'] ?? null) ? $revision['rooms'] : [] as $room) {
            if (! is_array($room)) {
                continue;
            }
            $occupancy = is_array($room['occupancy'] ?? null) ? $room['occupancy'] : [];
            $booking['rooms'][] = [
                'external_room_type_id' => is_string($room['room_type_id'] ?? null) ? $room['room_type_id'] : '',
                'external_rate_plan_id' => is_string($room['rate_plan_id'] ?? null) ? $room['rate_plan_id'] : null,
                'checkin_date' => self::date($room['checkin_date'] ?? null) ?? self::date($revision['arrival_date'] ?? null) ?? '',
                'checkout_date' => self::date($room['checkout_date'] ?? null) ?? self::date($revision['departure_date'] ?? null) ?? '',
                'occupancy' => [
                    'adults' => max(1, (int) ($occupancy['adults'] ?? 1)),
                    'children' => max(0, (int) ($occupancy['children'] ?? 0)),
                ],
                'amount_minor' => self::minor($room['amount'] ?? null) ?? 0,
            ];
        }

        return $booking;
    }

    /**
     * "200.00" / "200" / "200.5" / 200 → 20000 / 20000 / 20050 / 20000. Null when absent; REFUSED (throws) when present but not a
     * plain non-negative amount with at most two decimals.
     */
    public static function minor(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (! is_string($value) || preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', trim($value), $m) !== 1) {
            throw new InvalidArgumentException('Channex sent an amount that is not a plain two-decimal figure.');
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    private static function otaName(mixed $value): ?string
    {
        $name = self::text($value, 60);
        if ($name === null) {
            return null;
        }

        return self::OTA_NAMES[strtolower(str_replace([' ', '_', '-'], '', $name))] ?? $name;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $max);
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
