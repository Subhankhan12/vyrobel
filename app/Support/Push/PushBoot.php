<?php

declare(strict_types=1);

namespace App\Support\Push;

use App\Models\User;
use App\Services\Push\PushDevices;

/**
 * What a page's push script needs to start — ONE builder for the back office and the owner portal (2026-12-12, D-PUSH-OWNER), so
 * the two "Turn on for this browser" cards cannot drift. Null while the site has no push keys (the card then says "not set up").
 *
 * The browser's half of the truth (supported? blocked? on here?) is read by the script; the server's half is here: the public key
 * browsers subscribe with, how many devices this person has, and WHICH of them the server knows — by the sha256 of each address,
 * never the address itself.
 *
 * Each realm registers the same service worker under its OWN scope (`/app/`, `/owner/`), so an owner's subscription lives beside
 * the back office's, never inside it, and each realm's routes only ever touch the signed-in person's own devices.
 */
final class PushBoot
{
    /** realm => [scope, route-name prefix] */
    private const REALMS = [
        'operator' => ['/app/', 'app.push.'],
        'owner' => ['/owner/', 'owner.push.'],
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function for(User $user, string $realm): ?array
    {
        if (! WebPushConfig::ready() || ! isset(self::REALMS[$realm])) {
            return null;
        }
        [$scope, $prefix] = self::REALMS[$realm];
        $devices = app(PushDevices::class)->devices($user);

        $boot = [
            'key' => WebPushConfig::publicKey(),
            'known' => $devices->pluck('endpoint_hash')->values()->all(),
            'devices' => $devices->count(),
            'sw' => self::workerUrl(),
            'scope' => $scope,
            'csrf' => csrf_token(),
            'routes' => ['store' => route($prefix.'store'), 'destroy' => route($prefix.'destroy'), 'test' => route($prefix.'test')],
            // the words the script shows (one set for both realms — the same card, the same sentences)
            't' => [
                'checking' => __('livewire/operator/notification-preferences.push_checking'),
                'unsupported' => __('livewire/operator/notification-preferences.push_unsupported'),
                'blocked' => __('livewire/operator/notification-preferences.push_blocked'),
                'onHere' => __('livewire/operator/notification-preferences.push_on_here'),
                'offHere' => __('livewire/operator/notification-preferences.push_off_here'),
                'pillOn' => __('livewire/operator/notification-preferences.push_status_on'),
                'pillOff' => __('livewire/operator/notification-preferences.channel_off'),
                'pillBlocked' => __('livewire/operator/notification-preferences.push_status_blocked'),
                'working' => __('livewire/operator/notification-preferences.push_working'),
                'turnedOn' => __('livewire/operator/notification-preferences.push_turned_on'),
                'turnedOff' => __('livewire/operator/notification-preferences.push_turned_off'),
                'saidNo' => __('livewire/operator/notification-preferences.push_said_no'),
                'failed' => __('livewire/operator/notification-preferences.push_failed', ['reason' => ':reason']),
                'testResult' => __('livewire/operator/notification-preferences.push_test_result', ['sent' => ':sent', 'total' => ':total', 'failed' => ':failed', 'removed' => ':removed']),
                'testNone' => __('livewire/operator/notification-preferences.push_test_none'),
            ],
        ];
        $boot['counts'] = collect(range(0, PushDevices::MAX_DEVICES))
            ->mapWithKeys(fn (int $n): array => [$n => trans_choice('livewire/operator/notification-preferences.push_devices_count', $n, ['count' => $n])])->all();

        return $boot;
    }

    /**
     * What EVERY page of a realm needs to keep this browser's push working (2026-12-12): a browser renews its subscription on its
     * own (`pushsubscriptionchange`), and a key rotation makes the old one useless — so each page load compares what the browser
     * holds with what it last told the server, and re-registers if they differ. Null when push is not set up or the person has no
     * device on (nothing to keep alive — and a page never subscribes anyone who did not press "Turn on").
     *
     * @return array<string, string>|null
     */
    public static function sync(User $user, string $realm): ?array
    {
        if (! WebPushConfig::ready() || ! isset(self::REALMS[$realm])
            || app(PushDevices::class)->count($user) === 0) {
            return null;
        }
        [$scope, $prefix] = self::REALMS[$realm];

        return ['key' => (string) WebPushConfig::publicKey(), 'scope' => $scope, 'store' => route($prefix.'store'), 'csrf' => csrf_token()];
    }

    /** The service worker's address, versioned by its content so a changed worker is fetched again. */
    public static function workerUrl(): string
    {
        return '/push-sw.js?v='.substr((string) @sha1_file(public_path('push-sw.js')), 0, 10);
    }

    /** The scope a realm's service worker is registered under. */
    public static function scope(string $realm): string
    {
        return self::REALMS[$realm][0] ?? '/app/';
    }
}
