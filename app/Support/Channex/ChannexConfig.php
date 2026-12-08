<?php

declare(strict_types=1);

namespace App\Support\Channex;

/**
 * Release 2 · C — is the channel manager SET UP, and against which Channex? Two server settings, typed by him with one command
 * (`ops/secrets.sh channex`): CHANNEX_API_KEY (secret) and CHANNEX_BASE_URL (staging or production — nothing else is accepted).
 * Until both are right, every Channels control says "not set up" and nothing is sent anywhere.
 *
 * Read the SHAPE only — never the value. The key's own validity is proven by `php artisan channex:check` (one read-only call).
 */
final class ChannexConfig
{
    public const STAGING = 'https://staging.channex.io/api/v1';

    public const PRODUCTION = 'https://app.channex.io/api/v1';

    /** The OTAs this product names on the Channels page, by Channex's channel code (docs: channel-codes). */
    public const OTAS = ['BDC' => 'Booking.com', 'ABB' => 'Airbnb', 'EXP' => 'Expedia', 'VRB' => 'Vrbo'];

    public static function ready(): bool
    {
        return self::problems() === [];
    }

    /** @return list<string> what is missing or wrong, by SETTING NAME (never a value) */
    public static function problems(): array
    {
        $problems = [];
        if (self::apiKey() === '') {
            $problems[] = 'CHANNEX_API_KEY is not set';
        } elseif (preg_match('/^[A-Za-z0-9_\-+\/=.]{16,256}$/', self::apiKey()) !== 1) {
            $problems[] = 'CHANNEX_API_KEY is not in the shape of an API key';
        }
        if (self::mode() === null) {
            $problems[] = 'CHANNEX_BASE_URL is neither Channex staging nor Channex production';
        }

        return $problems;
    }

    public static function apiKey(): string
    {
        return trim((string) config('services.channex.api_key'));
    }

    public static function baseUrl(): string
    {
        return rtrim(trim((string) config('services.channex.base_url')), '/');
    }

    /** 'staging' | 'production' | null (anything else is refused, so a typo can never send to an unknown host). */
    public static function mode(): ?string
    {
        return match (self::baseUrl()) {
            self::STAGING => 'staging',
            self::PRODUCTION => 'production',
            default => null,
        };
    }

    /**
     * PRACTICE: the in-memory fake Channex instead of the real one. ⚠️ NEVER on production — there a fake would swallow every push
     * and every connect while the page said "connected". Elsewhere (tests, local) CHANNEX_FAKE chooses (default on). The ONE rule:
     * the container binding (AppServiceProvider) and the page's "practice mode" line both read it.
     */
    public static function practice(): bool
    {
        return ! app()->environment('production') && (bool) config('services.channex.fake', true);
    }

    /** The Channex web app (no /api/v1) — where the one-time channel-setup link opens. */
    public static function server(): string
    {
        return self::mode() === 'production' ? 'https://app.channex.io' : 'https://staging.channex.io';
    }
}
