<?php

declare(strict_types=1);

// Release 2 · B (2026-12-09, his request LIST-2026-12-08 line 27; minishlink/web-push approved "Yes, install it") — web push on
// /app/notification-preferences: the request-forgery wall on a device's address, the keys, self-only devices, the push column's
// gate (set up? a back-office catalogue event? the person's choice?), quiet hours, the send after commit, gone devices removed, the
// real sender's refusals, the key pair made into a pipe only, and the .env tool's shapes. Tests: WebPushTest, Vy10Vy12EnvSetToolTest.

$wp = 'tests/Feature/WebPushTest.php';
$env = 'tests/Feature/Vy10Vy12EnvSetToolTest.php';
$endpoint = 'app/Support/Push/PushEndpoint.php';
$config = 'app/Support/Push/WebPushConfig.php';
$devices = 'app/Services/Push/PushDevices.php';
$sender = 'app/Services/Push/WebPushSender.php';
$prefs = 'app/Services/NotificationPreferences.php';
$feed = 'app/Notifications/FeedNotification.php';
$channel = 'app/Notifications/Channels/WebPushChannel.php';
$controller = 'app/Http/Controllers/PushDeviceController.php';
$keys = 'app/Console/Commands/PushKeys.php';
$model = 'app/Models/PushSubscription.php';
$page = 'app/Livewire/Operator/OperatorNotificationPreferences.php';
$envset = 'ops/host/env-set.php';

$devicesTest = [['file' => $wp, 'filter' => 'keeps a device only for a browser push service']];

return [
    // ── the request-forgery wall: only a browser push service, over https, on its own port ───────────────────────────────────
    ['id' => 'R2-PUSH-M1', 'name' => 'A device address over plain http is kept', 'file' => $endpoint,
        'old' => "        if (! is_array(\$parts) || (\$parts['scheme'] ?? '') !== 'https') {",
        'new' => '        if (! is_array($parts)) {',
        'tests' => $devicesTest],
    ['id' => 'R2-PUSH-M2', 'name' => 'A host that merely ends in "push.apple.com" is a push service', 'file' => $endpoint,
        'old' => "    private const SUFFIXES = ['.push.services.mozilla.com', '.notify.windows.com', '.push.apple.com'];",
        'new' => "    private const SUFFIXES = ['.push.services.mozilla.com', '.notify.windows.com', 'push.apple.com'];",
        'tests' => $devicesTest],
    ['id' => 'R2-PUSH-M3', 'name' => 'An address with another port or credentials is kept', 'file' => $endpoint,
        'old' => "        if (isset(\$parts['user']) || isset(\$parts['pass']) || (isset(\$parts['port']) && \$parts['port'] !== 443)) {",
        'new' => '        if (false) {',
        'tests' => $devicesTest],
    ['id' => 'R2-PUSH-M4', 'name' => 'Keys that do not decode are kept', 'file' => $endpoint,
        'old' => "        return \$point !== null && strlen(\$point) === 65 && \$point[0] === \"\\x04\"\n            && \$secret !== null && strlen(\$secret) === 16;",
        'new' => '        return $point !== null || $secret !== null || true;',
        'tests' => $devicesTest],
    ['id' => 'R2-PUSH-M5', 'name' => 'The sender calls an address outside the push services', 'file' => $sender,
        'old' => "        if (! PushEndpoint::allowed(\$device->endpoint)) {\n            return new PushSendResult(false, true, 'not a browser push service');\n        }",
        'new' => '',
        'tests' => [['file' => $wp, 'filter' => 'encrypts each push to the device']]],
    ['id' => 'R2-PUSH-M6', 'name' => 'The sender tries to send while push is not set up', 'file' => $sender,
        'old' => "        if (! WebPushConfig::ready()) {\n            return new PushSendResult(false, false, 'push is not set up');\n        }",
        'new' => '',
        'tests' => [['file' => $wp, 'filter' => 'encrypts each push to the device']]],

    // ── the devices: one row per device, at most ten, self-only ──────────────────────────────────────────────────────────────
    ['id' => 'R2-PUSH-M7', 'name' => 'A device the push service calls gone is kept', 'file' => $devices,
        'old' => "            } elseif (\$result->gone) {\n                \$device->delete();",
        'new' => "            } elseif (false) {\n                \$device->delete();",
        'tests' => [['file' => $wp, 'filter' => 'pushes a notification to every device of the person']]],
    ['id' => 'R2-PUSH-M8', 'name' => 'The same browser signed in as someone else stays with the first person', 'file' => $devices,
        'old' => "            'user_id' => \$user->getKey(),\n            'endpoint' => \$endpoint,",
        'new' => "            'user_id' => \$existing?->user_id ?? \$user->getKey(),\n            'endpoint' => \$endpoint,",
        'tests' => $devicesTest],
    ['id' => 'R2-PUSH-M9', 'name' => 'There is no limit on devices', 'file' => $devices,
        'old' => "            && PushSubscription::query()->where('user_id', \$user->getKey())->count() >= self::MAX_DEVICES) {",
        'new' => '            && false) {',
        'tests' => $devicesTest],
    ['id' => 'R2-PUSH-M10', 'name' => 'Turning off by address removes another person\'s device', 'file' => $devices,
        'old' => "        return PushSubscription::query()\n            ->where('user_id', \$user->getKey())\n            ->where('endpoint_hash', PushSubscription::hashOf(\$endpoint))",
        'new' => "        return PushSubscription::query()\n            ->where('endpoint_hash', PushSubscription::hashOf(\$endpoint))",
        'tests' => [['file' => $wp, 'filter' => 'lets a person remove and test only their own devices']]],
    ['id' => 'R2-PUSH-M11', 'name' => 'Remove by id removes another person\'s device', 'file' => $devices,
        'old' => "        return PushSubscription::query()->where('user_id', \$user->getKey())->whereKey(\$id)->delete() > 0;",
        'new' => '        return PushSubscription::query()->whereKey($id)->delete() > 0;',
        'tests' => [['file' => $wp, 'filter' => 'lets a person remove and test only their own devices']]],
    ['id' => 'R2-PUSH-M12', 'name' => 'A device can be switched on while push is not set up', 'file' => $controller,
        'old' => "    public function store(Request \$request, PushDevices \$devices): JsonResponse\n    {\n        if (! WebPushConfig::ready()) {",
        'new' => "    public function store(Request \$request, PushDevices \$devices): JsonResponse\n    {\n        if (false) {",
        'tests' => [['file' => $wp, 'filter' => 'says push is not set up without the keys']]],
    ['id' => 'R2-PUSH-M13', 'name' => 'The device\'s address and keys are stored in the clear', 'file' => $model,
        'old' => "            'endpoint' => 'encrypted',\n            'public_key' => 'encrypted',\n            'auth_token' => 'encrypted',",
        'new' => '',
        'tests' => $devicesTest],
    ['id' => 'R2-PUSH-M14', 'name' => 'The device\'s address and keys appear in its array form', 'file' => $model,
        'old' => "    protected \$hidden = ['endpoint', 'public_key', 'auth_token'];",
        'new' => '    protected $hidden = [];',
        'tests' => $devicesTest],

    // ── the push column's gate ───────────────────────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-PUSH-M15', 'name' => 'Push is allowed while the site has no keys', 'file' => $prefs,
        'old' => "        if (! WebPushConfig::ready() || \$entry === null || ! in_array(self::PUSH, self::channelsFor(\$entry['audience']), true)",
        'new' => "        if (\$entry === null || ! in_array(self::PUSH, self::channelsFor(\$entry['audience']), true)",
        'tests' => [['file' => $wp, 'filter' => 'says push is not set up without the keys']]],
    ['id' => 'R2-PUSH-M16', 'name' => 'An event outside the catalogue pushes (push fails open)', 'file' => $prefs,
        'old' => "        if (! WebPushConfig::ready() || \$entry === null || ! in_array(self::PUSH, self::channelsFor(\$entry['audience']), true)",
        'new' => "        if (\$entry === null && WebPushConfig::ready()) {\n            return true;\n        }\n        if (! WebPushConfig::ready() || \$entry === null || ! in_array(self::PUSH, self::channelsFor(\$entry['audience']), true)",
        'tests' => [['file' => $wp, 'filter' => 'offers a real push box for every event once set up']]],
    // 2026-12-12 (D-PUSH-OWNER) — re-anchored: owners have a push column now; the rule that stays is that a GUEST never does
    ['id' => 'R2-PUSH-M17', 'name' => 'A guest event pushes, though the guest page has no push column', 'file' => $prefs,
        'old' => '        return in_array($audience, self::PUSH_AUDIENCES, true) ? [...self::CHANNELS, self::PUSH] : self::CHANNELS;',
        'new' => '        return [...self::CHANNELS, self::PUSH];',
        'tests' => [['file' => $wp, 'filter' => 'offers a real push box for every event once set up']]],
    ['id' => 'R2-PUSH-M18', 'name' => 'A save while push is not set up turns every push choice off', 'file' => $prefs,
        'old' => '            fn (string $channel): bool => $channel !== self::PUSH || WebPushConfig::ready()));',
        'new' => '            fn (string $channel): bool => true));',
        'tests' => [['file' => $wp, 'filter' => 'says push is not set up without the keys']]],
    ['id' => 'R2-PUSH-M19', 'name' => 'A person\'s push choice is ignored (the default always wins)', 'file' => $prefs,
        'old' => '        return $pref !== null ? (bool) $pref->enabled : $this->defaultFor($entry, self::PUSH);',
        'new' => '        return $this->defaultFor($entry, self::PUSH);',
        'tests' => [['file' => $wp, 'filter' => 'offers a real push box for every event once set up']]],
    ['id' => 'R2-PUSH-M20', 'name' => 'The push choice is written to nowhere', 'file' => $prefs,
        'old' => "        if (\$channel === self::PUSH) {\n            PushPreference::query()->updateOrCreate(\n                ['user_id' => \$user->getKey(), 'event_key' => \$eventKey],\n                ['enabled' => \$on],\n            );\n\n            return;\n        }",
        'new' => "        if (\$channel === self::PUSH) {\n            return;\n        }",
        'tests' => [['file' => $wp, 'filter' => 'offers a real push box for every event once set up']]],

    // ── delivery: who, when, after what ──────────────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-PUSH-M21', 'name' => 'Push ignores quiet hours', 'file' => $feed,
        'old' => '            && (NotificationPreferences::isAlwaysOn($this->eventKey()) || ! QuietHours::active($notifiable))',
        'new' => '            && true',
        'tests' => [['file' => $wp, 'filter' => 'asks for push only for a person with a device']]],
    ['id' => 'R2-PUSH-M22', 'name' => 'Quiet hours hold even an always-on event', 'file' => $feed,
        'old' => '            && (NotificationPreferences::isAlwaysOn($this->eventKey()) || ! QuietHours::active($notifiable))',
        'new' => '            && ! QuietHours::active($notifiable)',
        'tests' => [['file' => $wp, 'filter' => 'asks for push only for a person with a device']]],
    ['id' => 'R2-PUSH-M23', 'name' => 'A push is queued for someone with no device', 'file' => $feed,
        'old' => "            && PushSubscription::query()->where('user_id', \$notifiable->getKey())->exists()) {",
        'new' => '            && true) {',
        'tests' => [['file' => $wp, 'filter' => 'asks for push only for a person with a device']]],
    ['id' => 'R2-PUSH-M24', 'name' => 'A rolled-back change still pushes (the send does not wait for the commit)', 'file' => $channel,
        'old' => '        SendPushNotification::dispatch((string) $notifiable->getKey(), $notification->toWebPush($notifiable))->afterCommit();',
        'new' => '        SendPushNotification::dispatch((string) $notifiable->getKey(), $notification->toWebPush($notifiable));',
        'tests' => [['file' => $wp, 'filter' => 'never pushes for a change that was rolled back']]],

    // ── the keys ─────────────────────────────────────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-PUSH-M25', 'name' => 'push:keys writes the private key without --pipe', 'file' => $keys,
        'old' => "        if (! (bool) \$this->option('pipe')) {",
        'new' => '        if (false) {',
        'tests' => [['file' => $wp, 'filter' => 'makes the key pair only into a pipe']]],
    ['id' => 'R2-PUSH-M26', 'name' => 'push:keys replaces a pair already set', 'file' => $keys,
        'old' => "        if (WebPushConfig::ready()) {\n            \$this->refuse(",
        'new' => "        if (false) {\n            \$this->refuse(",
        'tests' => [['file' => $wp, 'filter' => 'makes the key pair only into a pipe']]],
    ['id' => 'R2-PUSH-M27', 'name' => 'Two halves of two pairs pass as one pair', 'file' => $config,
        'old' => '            return $es256->verify($public, $input, $es256->sign($private, $input));',
        'new' => "            return \$es256->sign(\$private, \$input) !== '';",
        'tests' => [['file' => $wp, 'filter' => 'makes the key pair only into a pipe']]],
    // 2026-12-12 — the page's push data is built by the shared PushBoot now (both realms)
    ['id' => 'R2-PUSH-M28', 'name' => 'The page carries the private key instead of the public one', 'file' => 'app/Support/Push/PushBoot.php',
        'old' => "            'key' => WebPushConfig::publicKey(),",
        'new' => "            'key' => WebPushConfig::privateKey(),",
        'tests' => [['file' => $wp, 'filter' => 'offers a real push box for every event once set up']]],
    ['id' => 'R2-PUSH-M29', 'name' => 'env-set takes any value as the push private key', 'file' => $envset,
        'old' => "        if (\$key === 'VAPID_PRIVATE_KEY' && preg_match('/^[A-Za-z0-9_-]{43}\$/', \$value) !== 1) {",
        'new' => '        if (false) {',
        'tests' => [['file' => $env, 'filter' => 'web-push private key arrives on standard input only']]],
    ['id' => 'R2-PUSH-M30', 'name' => 'env-set takes any value as the push public key', 'file' => $envset,
        'old' => "            'VAPID_PUBLIC_KEY' => preg_match('/^B[A-Za-z0-9_-]{86}\$/', \$value) === 1,",
        'new' => "            'VAPID_PUBLIC_KEY' => true,",
        'tests' => [['file' => $env, 'filter' => 'web-push private key arrives on standard input only']]],
    // ── push ends where the account's sessions end (DEC-3's reasoning) ──────────────────────────────────────────────────────
    ['id' => 'R2-PUSH-M31', 'name' => 'A password change keeps the push devices', 'file' => 'app/Models/User.php',
        'old' => "        \$pushDevicesRemoved = PushSubscription::query()->where('user_id', \$this->getKey())->delete();",
        'new' => '        $pushDevicesRemoved = 0;',
        'tests' => [['file' => $wp, 'filter' => 'removes every push device on a password change']]],
    ['id' => 'R2-PUSH-M32', 'name' => 'Signing out every other session keeps the push devices', 'file' => 'app/Support/Security/ActiveSessions.php',
        'old' => "        PushSubscription::query()->where('user_id', \$user->getKey())->delete();",
        'new' => '',
        'tests' => [['file' => $wp, 'filter' => 'removes every push device on a password change']]],
    ['id' => 'R2-PUSH-M33', 'name' => 'The sign-out form no longer turns this browser\'s push off', 'file' => 'resources/views/components/operator/shell.blade.php',
        'old' => "@if (\\App\\Support\\Push\\WebPushConfig::ready()) data-push-signout=\"{{ route('app.push.destroy') }}\" data-push-scope=\"/app/\" @endif",
        'new' => '',
        'tests' => [['file' => $wp, 'filter' => 'removes every push device on a password change']]],
    ['id' => 'R2-PUSH-M34', 'name' => 'The sign-out form offers push-off when push is not set up', 'file' => 'resources/views/components/operator/shell.blade.php',
        'old' => '@if (\\App\\Support\\Push\\WebPushConfig::ready()) data-push-signout=',
        'new' => '@if (true) data-push-signout=',
        'tests' => [['file' => $wp, 'filter' => 'removes every push device on a password change']]],
    ['id' => 'R2-PUSH-M35', 'name' => 'The push library gets no logger (its GMP/BCMath notice is thrown into every send)', 'file' => 'app/Services/Push/WebPushSender.php',
        'old' => '            logger: app(LoggerInterface::class),',
        'new' => '',
        'tests' => [['file' => $wp, 'filter' => 'hands the push library a logger']]],
];
