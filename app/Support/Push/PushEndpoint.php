<?php

declare(strict_types=1);

namespace App\Support\Push;

/**
 * Release 2 · B — may this site send a push to this address? A browser hands the page an "endpoint" URL, and the server later POSTs
 * to it. ⚠️ Taken on trust, that is a way to make the SERVER call any address a signed-in person names (an internal address, the
 * host's own services — request forgery). So only the browser push services are accepted, over https on the standard port:
 *
 *   · Chrome, Opera, Samsung Internet, Brave …  fcm.googleapis.com (android.googleapis.com, the older name)
 *   · Firefox                                   *.push.services.mozilla.com
 *   · Edge                                      *.notify.windows.com
 *   · Safari (macOS, iOS 16.4+)                 *.push.apple.com
 *
 * Checked when a device is added AND again before every send (a row from before a change in this list is not trusted either).
 */
final class PushEndpoint
{
    /** Exact hosts. */
    private const HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com'];

    /** Any host ending in one of these (the dot is part of it: "evil-push.apple.com.example" does not end in ".push.apple.com"). */
    private const SUFFIXES = ['.push.services.mozilla.com', '.notify.windows.com', '.push.apple.com'];

    public const MAX_LENGTH = 2048;

    public static function allowed(string $endpoint): bool
    {
        if ($endpoint === '' || strlen($endpoint) > self::MAX_LENGTH || preg_match('/[\s\x00-\x1F\x7F]/', $endpoint) === 1) {
            return false;
        }
        $parts = parse_url($endpoint);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return false;
        }
        if (in_array($host, self::HOSTS, true)) {
            return true;
        }
        foreach (self::SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The browser's two keys, checked by what they decode to: `p256dh` a 65-byte uncompressed P-256 point (first byte 0x04),
     * `auth` a 16-byte secret. Anything else cannot be encrypted to, and is refused when the device is added.
     */
    public static function keysValid(string $p256dh, string $auth): bool
    {
        $point = self::decode($p256dh);
        $secret = self::decode($auth);

        return $point !== null && strlen($point) === 65 && $point[0] === "\x04"
            && $secret !== null && strlen($secret) === 16;
    }

    private static function decode(string $value): ?string
    {
        if ($value === '' || strlen($value) > 200 || preg_match('/^[A-Za-z0-9_\-+\/]+={0,2}$/', $value) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr(rtrim($value, '='), '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
