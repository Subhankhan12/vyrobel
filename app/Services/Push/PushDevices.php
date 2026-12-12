<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Push\PushEndpoint;
use App\Support\Security\ActiveSessions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Release 2 · B — a person's push devices: the ONE place a device is added, removed or sent to. SELF-ONLY: every method takes the
 * signed-in User, and a device is only ever found among that user's own rows.
 *
 *   · add      — the browser's subscription, checked ({@see PushEndpoint}: a browser push service, keys that decode); one row per
 *                device (the same browser signed in as someone else moves to them — it must not keep getting the first person's
 *                notifications); at most {@see MAX_DEVICES} per person
 *   · deliver  — one payload to every device of one person; a device the push service calls gone (404/410) is removed, any other
 *                failure is recorded (status only) and the others still get theirs
 */
final class PushDevices
{
    public const MAX_DEVICES = 10;

    /** What fits comfortably in a push (4 KB less the encryption) and on a lock screen. */
    private const TITLE_MAX = 120;

    private const BODY_MAX = 300;

    public function __construct(private readonly PushSender $sender) {}

    /**
     * @throws InvalidArgumentException whose message is the reason's CODE (endpoint | keys | encoding | too_many) — nothing is stored
     */
    public function add(User $user, string $endpoint, string $p256dh, string $auth, string $encoding, string $userAgent): PushSubscription
    {
        if (! PushEndpoint::allowed($endpoint)) {
            throw new InvalidArgumentException('endpoint');
        }
        if (! PushEndpoint::keysValid($p256dh, $auth)) {
            throw new InvalidArgumentException('keys');
        }
        if (! in_array($encoding, ['aes128gcm', 'aesgcm'], true)) {
            throw new InvalidArgumentException('encoding');
        }

        $hash = PushSubscription::hashOf($endpoint);
        $existing = PushSubscription::query()->where('endpoint_hash', $hash)->first();
        if ($existing === null
            && PushSubscription::query()->where('user_id', $user->getKey())->count() >= self::MAX_DEVICES) {
            throw new InvalidArgumentException('too_many');
        }

        $row = $existing ?? new PushSubscription(['endpoint_hash' => $hash]);
        $row->fill([
            'user_id' => $user->getKey(),
            'endpoint' => $endpoint,
            'public_key' => $p256dh,
            'auth_token' => $auth,
            'content_encoding' => $encoding,
            'device_label' => $userAgent !== '' ? Str::limit(ActiveSessions::describeUserAgent($userAgent), 78, '') : null,
            'failures' => 0,
            'last_failure' => null,
            'last_failed_at' => null,
        ])->save();

        return $row;
    }

    /** This person's device with this address, if it is theirs — removed. Another person's row is never touched. */
    public function removeEndpoint(User $user, string $endpoint): bool
    {
        return PushSubscription::query()
            ->where('user_id', $user->getKey())
            ->where('endpoint_hash', PushSubscription::hashOf($endpoint))
            ->delete() > 0;
    }

    /** Whether this person still has the device with this address hash (2026-12-12, before a re-registration replaces it). */
    public function hasHash(User $user, string $hash): bool
    {
        return PushSubscription::query()->where('user_id', $user->getKey())->where('endpoint_hash', $hash)->exists();
    }

    /** This person's device with this address hash, if it is theirs — removed (2026-12-12, the re-registration's old row). */
    public function removeHash(User $user, string $hash): bool
    {
        return PushSubscription::query()
            ->where('user_id', $user->getKey())
            ->where('endpoint_hash', $hash)
            ->delete() > 0;
    }

    public function removeById(User $user, string $id): bool
    {
        return PushSubscription::query()->where('user_id', $user->getKey())->whereKey($id)->delete() > 0;
    }

    public function count(User $user): int
    {
        return PushSubscription::query()->where('user_id', $user->getKey())->count();
    }

    /** @return Collection<int, PushSubscription> */
    public function devices(User $user)
    {
        return PushSubscription::query()->where('user_id', $user->getKey())->orderByDesc('created_at')->get();
    }

    /**
     * The payload every push carries — what the service worker shows. Short enough for any push service and a lock screen.
     *
     * @return array{title: string, body: string, url: string, tag: string}
     */
    public static function payload(string $title, string $body, string $url, string $tag): array
    {
        return [
            'title' => Str::limit($title, self::TITLE_MAX),
            'body' => Str::limit($body, self::BODY_MAX),
            'url' => $url,
            'tag' => Str::limit($tag, 60, ''),
        ];
    }

    /**
     * One payload to every device of one person.
     *
     * @param  array{title: string, body: string, url: string, tag: string}  $payload
     * @return array{sent: int, failed: int, removed: int}
     */
    public function deliver(User $user, array $payload): array
    {
        $json = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $out = ['sent' => 0, 'failed' => 0, 'removed' => 0];

        foreach ($this->devices($user) as $device) {
            $result = $this->sender->send($device, $json);

            if ($result->ok) {
                $device->forceFill(['last_sent_at' => now(), 'failures' => 0])->save();
                $out['sent']++;
            } elseif ($result->gone) {
                $device->delete();
                $out['removed']++;
            } else {
                $device->forceFill([
                    'last_failed_at' => now(),
                    'last_failure' => Str::limit((string) $result->failure, 38, ''),
                    'failures' => min(65535, $device->failures + 1),
                ])->save();
                $out['failed']++;
            }
        }

        return $out;
    }
}
