<?php

declare(strict_types=1);

namespace App\Support\Push;

use App\Services\NotificationPreferences;
use Base64Url\Base64Url;
use Jose\Component\Core\JWK;
use Jose\Component\Signature\Algorithm\ES256;
use Throwable;

/**
 * Release 2 · B — is web push SET UP on this site? The ONE answer: the page's "Not set up" tag, the push column, the gate in
 * {@see NotificationPreferences::allows()} and the sender all read it, so they can never disagree.
 *
 * Set up = a VAPID public key (65 bytes, an uncompressed P-256 point: 87 base64url characters starting "B") and a private key
 * (32 bytes: 43 base64url characters). Shapes only — cheap enough for every request. Whether the two belong together is proven by
 * `push:check` (it signs with one and verifies with the other), never assumed.
 *
 * ⚠️ Nothing here ever returns or prints the private key's VALUE; {@see privateKey()} is for the sender alone.
 */
final class WebPushConfig
{
    private const PUBLIC_SHAPE = '/^B[A-Za-z0-9_-]{86}$/';

    private const PRIVATE_SHAPE = '/^[A-Za-z0-9_-]{43}$/';

    public static function ready(): bool
    {
        return self::problems() === [];
    }

    /**
     * What stops push from working, in plain words (the setting's NAME, never its value). Empty = set up.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $problems = [];
        $public = self::publicKey();
        $private = self::privateKey();

        if ($public === '') {
            $problems[] = 'VAPID_PUBLIC_KEY is not set';
        } elseif (preg_match(self::PUBLIC_SHAPE, $public) !== 1) {
            $problems[] = 'VAPID_PUBLIC_KEY is not a web-push public key (87 characters, starting B)';
        }
        if ($private === '') {
            $problems[] = 'VAPID_PRIVATE_KEY is not set';
        } elseif (preg_match(self::PRIVATE_SHAPE, $private) !== 1) {
            $problems[] = 'VAPID_PRIVATE_KEY is not a web-push private key (43 characters)';
        }

        return $problems;
    }

    /**
     * Do the two keys belong together? Proven, not assumed: a test message is signed with the private key (ES256, as every push is
     * signed) and checked against the public key. A pair that does not match signs pushes every push service refuses. Only
     * meaningful once {@see problems()} is empty; never returns or prints either key.
     */
    public static function pairMatches(): bool
    {
        if (! self::ready()) {
            return false;
        }

        try {
            $point = Base64Url::decode(self::publicKey());
            $x = Base64Url::encode(substr($point, 1, 32));
            $y = Base64Url::encode(substr($point, 33, 32));
            $private = new JWK(['kty' => 'EC', 'crv' => 'P-256', 'x' => $x, 'y' => $y, 'd' => self::privateKey()]);
            $public = new JWK(['kty' => 'EC', 'crv' => 'P-256', 'x' => $x, 'y' => $y]);
            $input = 'vyrobel-push-pair-check.'.bin2hex(random_bytes(8));
            $es256 = new ES256;

            return $es256->verify($public, $input, $es256->sign($private, $input));
        } catch (Throwable) {
            return false;
        }
    }

    /** The public key — public by design: every browser that switches push on is given it. Empty when unset. */
    public static function publicKey(): string
    {
        return trim((string) config('services.webpush.public_key'));
    }

    /** ⚠️ The sender's alone. Never printed, logged or put in a page. */
    public static function privateKey(): string
    {
        return trim((string) config('services.webpush.private_key'));
    }

    /** How a push service can reach the sender: VAPID_SUBJECT, or else the site's own address. */
    public static function subject(): string
    {
        $subject = trim((string) config('services.webpush.subject'));

        return $subject !== '' ? $subject : rtrim((string) config('app.url'), '/');
    }
}
