<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use App\Providers\AppServiceProvider;

/**
 * Stripe's ONE switch between its two key sets (Release 2 · A1, 2026-12-08 — his answer "Server settings + one command":
 * a test set and a live set, and STRIPE_MODE; he types each key himself, `ops/secrets.sh stripe-test | stripe-live`).
 *
 * This is the one place that says which set is active and why the REAL client may not speak to Stripe. When it may not, the
 * binding ({@see AppServiceProvider}) uses the {@see FakeStripeClient} — {@see StripeSafetyGuard}'s posture, widened:
 *  - STRIPE_MODE must be exactly "test" or "live" (unset = test). Any other value refuses: a typo never picks a set.
 *  - The secret key must be there and belong to that mode (`sk_test_`/`rk_test_` for test, `sk_live_`/`rk_live_` for live).
 *    A publishable key, when set, must be a `pk_` key of the same mode — a test publishable key beside a live secret refuses.
 *  - Live only in production, and only once STRIPE_LIVE_CONFIRMED is set: HIS step, after F5 (OPEN.md). Never an agent's.
 *
 * The flat `services.stripe.{key,secret,webhook_secret,connect_webhook_secret}` hold the ACTIVE set (config/services.php
 * resolves them), so every existing reader keeps working; the two named sets are read only by the preflight check.
 * ⚠️ A reason names a SETTING, never its value (RULES Part 1, hard rule 1) — they are logged and printed.
 */
final class StripeMode
{
    public const TEST = 'test';

    public const LIVE = 'live';

    /** What the bound client actually speaks to: no network at all. */
    public const FAKE = 'fake';

    /** The configured mode — or null when STRIPE_MODE is neither "test" nor "live". */
    public static function configured(): ?string
    {
        $raw = config('services.stripe.mode');
        $mode = $raw === null || trim((string) $raw) === '' ? self::TEST : strtolower(trim((string) $raw));

        return in_array($mode, [self::TEST, self::LIVE], true) ? $mode : null;
    }

    /** The mode a Stripe key belongs to, read from its prefix (secret, restricted or publishable) — null when it is not one. */
    public static function ofKey(?string $key): ?string
    {
        if (! is_string($key)) {
            return null;
        }
        foreach (['sk_', 'rk_', 'pk_'] as $kind) {
            if (str_starts_with($key, $kind.'test_')) {
                return self::TEST;
            }
            if (str_starts_with($key, $kind.'live_')) {
                return self::LIVE;
            }
        }

        return null;
    }

    /**
     * Why the REAL client may not speak to Stripe now. An empty list means it may.
     *
     * @return list<string>
     */
    public static function refusals(string $environment): array
    {
        $mode = self::configured();
        if ($mode === null) {
            return ['STRIPE_MODE is neither "test" nor "live".'];
        }

        $set = strtoupper($mode);
        $reasons = [];
        $secret = trim((string) config('services.stripe.secret'));
        if ($secret === '') {
            $reasons[] = "There is no {$mode}-mode secret key (STRIPE_{$set}_SECRET).";
        } elseif (str_starts_with($secret, 'pk_') || self::ofKey($secret) !== $mode) {
            $reasons[] = "STRIPE_{$set}_SECRET is not a {$mode}-mode secret key.";
        }

        $publishable = trim((string) config('services.stripe.key'));
        if ($publishable !== '' && (! str_starts_with($publishable, 'pk_') || self::ofKey($publishable) !== $mode)) {
            $reasons[] = "STRIPE_{$set}_PUBLISHABLE is not a {$mode}-mode publishable key.";
        }

        if ($mode === self::LIVE && $environment !== 'production') {
            $reasons[] = 'Live mode is refused outside production.';
        }
        if ($mode === self::LIVE && ! (bool) config('services.stripe.live_confirmed', false)) {
            $reasons[] = 'Live mode waits for STRIPE_LIVE_CONFIRMED — his step, after F5.';
        }

        return $reasons;
    }

    /**
     * Release 2 · A10 — why ONE NAMED key set (test or live, active or not) may not be used to speak to Stripe: its secret key is
     * missing or of the other mode; its publishable key, when set, is not a `pk_` key of that mode; live outside production. Read by
     * `stripe:preflight` and `stripe:setup`, which work on a set BEFORE it is switched on. An empty list means it may.
     *
     * @return list<string>
     */
    public static function setRefusals(string $mode, string $environment): array
    {
        if (! in_array($mode, [self::TEST, self::LIVE], true)) {
            return ['The mode must be "test" or "live".'];
        }

        $set = strtoupper($mode);
        $reasons = [];
        $secret = trim((string) config("services.stripe.{$mode}.secret"));
        if ($secret === '') {
            $reasons[] = "There is no {$mode}-mode secret key (STRIPE_{$set}_SECRET).";
        } elseif (str_starts_with($secret, 'pk_') || self::ofKey($secret) !== $mode) {
            $reasons[] = "STRIPE_{$set}_SECRET is not a {$mode}-mode secret key.";
        }

        $publishable = trim((string) config("services.stripe.{$mode}.key"));
        if ($publishable !== '' && (! str_starts_with($publishable, 'pk_') || self::ofKey($publishable) !== $mode)) {
            $reasons[] = "STRIPE_{$set}_PUBLISHABLE is not a {$mode}-mode publishable key.";
        }

        if ($mode === self::LIVE && $environment !== 'production') {
            $reasons[] = 'Live mode is refused outside production.';
        }

        return $reasons;
    }

    /** What the bound client speaks to: {@see FAKE} (no network), {@see TEST} or {@see LIVE}. */
    public static function effective(string $environment): string
    {
        if ((bool) config('services.stripe.fake', true) || self::refusals($environment) !== []) {
            return self::FAKE;
        }

        return (string) self::configured();
    }
}
