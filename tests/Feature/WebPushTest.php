<?php

use App\Jobs\SendPushNotification;
use App\Models\AuditEvent;
use App\Models\PushPreference;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\FeedNotification;
use App\Services\NotificationPreferences;
use App\Services\Push\FakePushSender;
use App\Services\Push\PushDevices;
use App\Services\Push\PushSender;
use App\Services\Push\PushSendResult;
use App\Services\Push\WebPushSender;
use App\Support\Push\PushEndpoint;
use App\Support\Push\WebPushConfig;
use Base64Url\Base64Url;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Jose\Component\Core\JWK;
use Jose\Component\Signature\Algorithm\ES256;
use Minishlink\WebPush\Utils;
use Minishlink\WebPush\VAPID;
use Psr\Log\LoggerInterface;

uses(DatabaseTransactions::class);

// RELEASE 2 · B — WEB PUSH on /app/notification-preferences (his request, LIST-2026-12-08 line 27): real browser and device push —
// the permission request and the device list, a push column for every event that is saved and obeyed, statuses that say what is
// true ("not set up" only while the site has no keys), and delivery to every device of the person, proven here down to the bytes:
// the real sender's request is captured, its signature checked against the site's public key, and its message DECRYPTED with the
// device's own key.

const WP_FCM = 'https://fcm.googleapis.com/fcm/send/';

/** A fresh VAPID pair in the config (as `ops/secrets.sh push-keys` leaves it) — returns it. */
function wpKeys(): array
{
    $pair = VAPID::createVapidKeys();
    config(['services.webpush.public_key' => $pair['publicKey'], 'services.webpush.private_key' => $pair['privateKey'], 'services.webpush.subject' => 'https://vyrobel.test']);

    return $pair;
}

function wpFake(): FakePushSender
{
    $fake = new FakePushSender;
    app()->instance(PushSender::class, $fake);

    return $fake;
}

/** A browser's own key pair, as PushManager.subscribe() makes it: [p256dh, auth, the private key (stays "in the browser")]. */
function wpBrowser(): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $ec = openssl_pkey_get_details($key)['ec'];
    $point = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

    return [Base64Url::encode($point), Base64Url::encode(random_bytes(16)), $key];
}

function wpDevice(User $user, ?string $endpoint = null): PushSubscription
{
    [$p256dh, $auth] = wpBrowser();

    return app(PushDevices::class)->add($user, $endpoint ?? WP_FCM.bin2hex(random_bytes(8)), $p256dh, $auth, 'aes128gcm', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/151.0.0.0 Safari/537.36');
}

/** A notification of one catalogue event, as every real one is built. */
function wpNotice(string $event = 'new_booking'): FeedNotification
{
    return new class($event) extends FeedNotification
    {
        public function __construct(private string $event) {}

        public function eventKey(): string
        {
            return $this->event;
        }

        public function category(): string
        {
            return 'front_desk';
        }

        public function data(object $notifiable): array
        {
            return [
                'title' => $this->t('title', 'livewire/operator/notification-preferences.page_title'),
                'context' => 'Room 12 · 3 nights',
                'url' => '/app/reservations',
                'category' => 'front_desk',
            ];
        }
    };
}

// ── 1. Without the keys: "not set up", display-only boxes — and a save leaves every push choice as it was ────────────────────────
it('says push is not set up without the keys, offers no push box, and a save leaves push choices alone', function () {
    config(['services.webpush.public_key' => null, 'services.webpush.private_key' => null]);
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Unset']);
    PushPreference::query()->create(['user_id' => $user->id, 'event_key' => 'low_rating', 'enabled' => true]);

    $page = $this->actingAs($user)->get('/app/notification-preferences')->assertOk();
    $page->assertSee(__('livewire/operator/notification-preferences.not_set_up_tag'))
        ->assertSee(__('livewire/operator/notification-preferences.push_not_available'))
        ->assertDontSee('name="prefs[new_booking][push]"', false)
        ->assertDontSee('vy-push-data', false);

    $this->actingAs($user)->post('/app/notification-preferences', ['prefs' => ['new_booking' => ['in_app' => '1']]])->assertRedirect();

    [$p256dh, $auth] = wpBrowser();   // and no device can be switched on: there is nothing to switch on
    $this->actingAs($user)->postJson('/app/push-devices', ['endpoint' => WP_FCM.'unset', 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]])->assertStatus(409);
    $this->actingAs($user)->postJson('/app/push-devices/test')->assertStatus(409);

    expect(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and((bool) PushPreference::query()->where('user_id', $user->id)->where('event_key', 'low_rating')->value('enabled'))->toBeTrue()
        ->and(PushPreference::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(app(NotificationPreferences::class)->allows($user, 'low_rating', 'push'))->toBeFalse();   // not set up → nothing pushes
});

// ── 2. With the keys: real boxes, saved, and the gate obeys them ───────────────────────────────────────────────────────────────────
it('offers a real push box for every event once set up, saves the choices, and the gate obeys them', function () {
    $pair = wpKeys();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Ready']);

    $page = $this->actingAs($user)->get('/app/notification-preferences')->assertOk();
    foreach (NotificationPreferences::catalogFor('operator') as $key => $entry) {
        if ($key !== 'daily_summary') {
            $page->assertSee('name="prefs['.$key.'][push]"', false);
        }
    }
    $page->assertSee($pair['publicKey'])                       // the public key is public by design
        ->assertDontSee($pair['privateKey'])                   // ⚠️ the private key never reaches a page
        ->assertDontSee(__('livewire/operator/notification-preferences.not_set_up_tag').'</span></div><div class="vy-np-chan-detail">'.__('livewire/operator/notification-preferences.push_not_available'), false)
        ->assertSee(__('livewire/operator/notification-preferences.quiet_hours_help_push'));

    // new_booking push OFF (absent), low_rating push ON, and an always-on event "posted off"
    $this->actingAs($user)->post('/app/notification-preferences', ['prefs' => [
        'new_booking' => ['in_app' => '1'],
        'low_rating' => ['in_app' => '1', 'push' => '1'],
    ]])->assertRedirect();

    $prefs = app(NotificationPreferences::class);
    expect((bool) PushPreference::query()->where('user_id', $user->id)->where('event_key', 'new_booking')->value('enabled'))->toBeFalse()
        ->and($prefs->allows($user, 'new_booking', 'push'))->toBeFalse()
        ->and($prefs->allows($user, 'low_rating', 'push'))->toBeTrue()
        ->and($prefs->allows($user, 'support_access', 'push'))->toBeTrue()             // always on — the save forced it on
        ->and($prefs->allows($user, 'not_in_the_catalogue', 'push'))->toBeFalse()      // push never fails open
        ->and($prefs->allows($user, 'guest_booking_confirmed', 'push'))->toBeFalse()   // a guest event: their page has no push column
        ->and($prefs->allows((object) [], 'low_rating', 'push'))->toBeFalse()          // never a non-person
        ->and($prefs->allows($user, 'new_booking', 'in_app'))->toBeTrue();             // the other channels are untouched

    // a choice never saved takes the in-app default (on for new_device_login, off for the digest)
    $fresh = operatorUser($s, ['name' => 'Push Defaults']);
    expect($prefs->allows($fresh, 'new_device_login', 'push'))->toBeTrue()
        ->and($prefs->allows($fresh, 'daily_summary', 'push'))->toBeFalse()
        ->and($prefs->groupedFor($fresh, 'operator')['Front desk'][0]['state'])->toHaveKey('push');
    // 2026-12-12 (D-PUSH-OWNER, his word) — the owner page HAS a push column now; a guest's still has none
    foreach ($prefs->statesFor($fresh, 'owner') as $states) {
        expect($states)->toHaveKey('push');
    }
    foreach ($prefs->statesFor($fresh, 'guest') as $states) {
        expect($states)->not->toHaveKey('push');
    }
});

// ── 3. A device is kept only for a browser push service, with keys that decode ─────────────────────────────────────────────────────
it('keeps a device only for a browser push service with valid keys, one row per device, at most ten', function () {
    wpKeys();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Devices']);
    [$p256dh, $auth] = wpBrowser();
    $post = fn (string $endpoint, ?string $p = null, ?string $a = null) => $this->actingAs($user)->postJson('/app/push-devices', [
        'endpoint' => $endpoint, 'keys' => ['p256dh' => $p ?? $p256dh, 'auth' => $a ?? $auth], 'contentEncoding' => 'aes128gcm',
    ]);

    // ⚠️ the request-forgery wall: the server would POST to whatever address is kept
    foreach ([
        'http://fcm.googleapis.com/fcm/send/x',          // not https
        'https://127.0.0.1/push',                         // the host itself
        'https://169.254.169.254/latest/meta-data',       // a cloud metadata address
        'https://fcm.googleapis.com.evil.example/x',      // a look-alike host
        'https://evilpush.apple.com/x',                   // "push.apple.com" without the dot before it
        'https://user:pw@fcm.googleapis.com/x',           // credentials in the address
        'https://fcm.googleapis.com:8443/x',              // another port
    ] as $bad) {
        $post($bad)->assertStatus(422);
    }
    $post(WP_FCM.'k', 'not-a-key')->assertStatus(422);                                     // keys that do not decode
    $post(WP_FCM.'k', $p256dh, Base64Url::encode(random_bytes(8)))->assertStatus(422);    // an auth secret of the wrong size
    expect(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(0);

    foreach (['https://fcm.googleapis.com/fcm/send/a', 'https://updates.push.services.mozilla.com/wpush/v2/b',
        'https://wns2-par02p.notify.windows.com/w/?token=c', 'https://web.push.apple.com/d'] as $good) {
        expect(PushEndpoint::allowed($good))->toBeTrue();
    }
    $post(WP_FCM.'one')->assertOk()->assertJson(['ok' => true, 'devices' => 1]);
    $post(WP_FCM.'one')->assertOk()->assertJson(['devices' => 1]);                       // the same browser again: still one row

    $row = PushSubscription::query()->where('user_id', $user->id)->firstOrFail();
    $raw = DB::table('push_subscriptions')->where('id', $row->id)->first();
    expect($row->endpoint)->toBe(WP_FCM.'one')
        ->and($raw->endpoint)->not->toContain('fcm.googleapis.com')                        // stored encrypted
        ->and($raw->auth_token)->not->toBe($auth)
        ->and($row->toArray())->not->toHaveKeys(['endpoint', 'public_key', 'auth_token']); // never in an array or JSON form

    // the same browser signed in as someone else moves to them — it must not keep getting the first person's notifications
    $other = operatorUser($s, ['name' => 'Push Second']);
    $this->actingAs($other)->postJson('/app/push-devices', ['endpoint' => WP_FCM.'one', 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]])->assertOk();
    expect(PushSubscription::query()->where('endpoint_hash', PushSubscription::hashOf(WP_FCM.'one'))->value('user_id'))->toBe($other->id)
        ->and(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(0);

    for ($i = 0; $i < PushDevices::MAX_DEVICES; $i++) {
        wpDevice($user, WP_FCM.'many-'.$i);   // through the service: the route is rate-limited (20 a minute)
    }
    $post(WP_FCM.'one-too-many')->assertStatus(422);
    expect(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(PushDevices::MAX_DEVICES);
});

// ── 4. Self-only ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────
it('lets a person remove and test only their own devices', function () {
    wpKeys();
    $fake = wpFake();
    $s = seedScenario(1);
    $a = operatorUser($s, ['name' => 'Push A']);
    $b = operatorUser($s, ['name' => 'Push B']);
    $bDevice = wpDevice($b, WP_FCM.'b-device');
    $aDevice = wpDevice($a, WP_FCM.'a-device');

    $this->actingAs($a)->post('/app/push-devices/'.$bDevice->id.'/remove')->assertRedirect();
    $this->actingAs($a)->deleteJson('/app/push-devices', ['endpoint' => WP_FCM.'b-device'])->assertOk()->assertJson(['removed' => false]);
    expect(PushSubscription::query()->whereKey($bDevice->id)->exists())->toBeTrue();

    $this->actingAs($a)->postJson('/app/push-devices/test')->assertOk()->assertJson(['sent' => 1, 'failed' => 0, 'removed' => 0, 'devices' => 1]);
    expect(collect($fake->sent)->pluck('device')->all())->toBe([$aDevice->id])
        ->and($fake->sent[0]['payload']['title'])->toBe(__('php/http/controllers/push_device_controller.test_title'));

    $this->actingAs($a)->post('/app/push-devices/'.$aDevice->id.'/remove')->assertRedirect('/app/notification-preferences');
    expect(PushSubscription::query()->whereKey($aDevice->id)->exists())->toBeFalse();
});

// ── 5. Delivery: queued after commit, in the reader's language, to every device; a gone one removed, a failing one recorded ──────
it('pushes a notification to every device of the person, removes a gone device and records a failing one', function () {
    wpKeys();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Delivery']);
    $user->forceFill(['locale' => 'de'])->save();
    $ok = wpDevice($user, WP_FCM.'ok');
    $gone = wpDevice($user, WP_FCM.'gone');
    $broken = wpDevice($user, WP_FCM.'broken');

    Queue::fake();
    $user->notify(wpNotice('new_booking'));

    Queue::assertPushed(SendPushNotification::class, function (SendPushNotification $job) use ($user): bool {
        return $job->userId === $user->id
            && $job->payload['title'] === __('livewire/operator/notification-preferences.page_title', [], 'de')
            && $job->payload['title'] !== __('livewire/operator/notification-preferences.page_title', [], 'en')
            && $job->payload['body'] === 'Room 12 · 3 nights'
            && $job->payload['url'] === url('/app/reservations')
            && $job->payload['tag'] !== '';
    });

    $fake = wpFake();
    $fake->answer[WP_FCM.'gone'] = new PushSendResult(false, true, 'HTTP 410');
    $fake->answer[WP_FCM.'broken'] = new PushSendResult(false, false, 'HTTP 500');
    $job = Queue::pushed(SendPushNotification::class)->first();
    $job->handle(app(PushDevices::class));

    expect($fake->sent)->toHaveCount(3)
        ->and($ok->fresh()->last_sent_at)->not->toBeNull()
        ->and(PushSubscription::query()->whereKey($gone->id)->exists())->toBeFalse()
        ->and($broken->fresh()->failures)->toBe(1)
        ->and($broken->fresh()->last_failure)->toBe('HTTP 500');

    // switched off → the same notification queues no push
    Queue::fake();
    app(NotificationPreferences::class)->save($user, 'operator', ['new_booking' => ['in_app' => true, 'push' => false]]);
    $user->notify(wpNotice('new_booking'));
    Queue::assertNotPushed(SendPushNotification::class);
});

it('never pushes for a change that was rolled back — the send waits for the commit', function () {
    wpKeys();
    $fake = wpFake();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Rollback']);
    wpDevice($user);

    try {
        DB::transaction(function () use ($user): void {
            $user->notify(wpNotice('new_booking'));
            throw new RuntimeException('the booking failed');
        });
    } catch (RuntimeException) {
    }
    expect($fake->sent)->toBe([]);

    DB::transaction(fn () => $user->notify(wpNotice('new_booking')));   // committed → sent (the suite's queue runs it at once)
    expect($fake->sent)->toHaveCount(1);
});

it('asks for push only for a person with a device, and holds it in their quiet hours unless the event is always on', function () {
    wpKeys();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Quiet']);

    expect(wpNotice('new_booking')->via($user))->not->toContain(WebPushChannel::class);   // no device yet
    wpDevice($user);
    expect(wpNotice('new_booking')->via($user))->toContain(WebPushChannel::class);

    $this->travelTo(now()->setTime(12, 0));
    $user->forceFill(['quiet_hours_start' => '11:00', 'quiet_hours_end' => '13:00'])->save();
    expect(wpNotice('new_booking')->via($user))->not->toContain(WebPushChannel::class)
        ->and(wpNotice('new_booking')->via($user))->toContain('database')                  // the feed keeps it
        ->and(wpNotice('support_access')->via($user))->toContain(WebPushChannel::class);   // always on comes through

    config(['services.webpush.private_key' => null]);                                      // the keys gone: nothing pushes
    $user->forceFill(['quiet_hours_start' => null, 'quiet_hours_end' => null])->save();
    expect(wpNotice('new_booking')->via($user))->not->toContain(WebPushChannel::class);
});

// ── 5b. 🔬 2026-12-09 — GitHub's image has neither gmp nor bcmath: the library's "install GMP or BCMath" notice went through
//    trigger_error(), Laravel threw it, and the real sender failed every push with 'ErrorException' — on GitHub only.
it('hands the push library a logger — its "install GMP or BCMath" notice is logged, never thrown into a send', function () {
    wpKeys();
    $sender = new WebPushSender(new GuzzleClient(['handler' => HandlerStack::create(new MockHandler([new Response(201)]))]));
    $client = (fn () => $this->client())->call($sender);
    $logger = (fn () => $this->logger)->call($client);
    expect($logger)->toBeInstanceOf(LoggerInterface::class);

    // The danger it removes, on the library's own notice path: with no logger the notice is an exception in this app.
    $notice = new ReflectionMethod(Utils::class, 'logNotice');
    expect(fn () => $notice->invoke(null, 'It is highly recommended to install the GMP or BCMath extension', null))->toThrow(ErrorException::class);
    expect(fn () => $notice->invoke(null, 'It is highly recommended to install the GMP or BCMath extension', $logger))->not->toThrow(Throwable::class);
});

// ── 6. The REAL sender: the request captured, the signature checked, the message decrypted with the device's key ─────────────────
it('encrypts each push to the device and signs it with the site’s key — decrypted here with the device’s own key', function () {
    $pair = wpKeys();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Real']);
    [$p256dh, $auth, $browserKey] = wpBrowser();
    $device = app(PushDevices::class)->add($user, WP_FCM.'real-device', $p256dh, $auth, 'aes128gcm', '');

    $history = [];
    $stack = HandlerStack::create(new MockHandler([new Response(201), new Response(410), new Response(500)]));
    $stack->push(Middleware::history($history));
    $sender = new WebPushSender(new GuzzleClient(['handler' => $stack, 'http_errors' => false]));

    $payload = json_encode(PushDevices::payload('Nová rezervace', 'Room 12 · 3 nights', 'https://vyrobel.test/app/reservations', 'tag-1'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    expect($sender->send($device, $payload))->toEqual(new PushSendResult(true));

    $request = $history[0]['request'];
    expect($request->getMethod())->toBe('POST')
        ->and((string) $request->getUri())->toBe(WP_FCM.'real-device')
        ->and($request->getHeaderLine('Content-Encoding'))->toBe('aes128gcm')
        ->and($request->getHeaderLine('TTL'))->toBe('86400');

    // the signature: "vapid t=<JWT>, k=<the site's public key>", the JWT signed with the private key, for the push service
    expect(preg_match('/^vapid t=([^,]+), k=(.+)$/', $request->getHeaderLine('Authorization'), $m))->toBe(1)
        ->and($m[2])->toBe($pair['publicKey']);
    [$h, $p, $sig] = explode('.', $m[1]);
    $point = Base64Url::decode($pair['publicKey']);
    $public = new JWK(['kty' => 'EC', 'crv' => 'P-256', 'x' => Base64Url::encode(substr($point, 1, 32)), 'y' => Base64Url::encode(substr($point, 33, 32))]);
    $claims = json_decode(Base64Url::decode($p), true);
    expect((new ES256)->verify($public, $h.'.'.$p, Base64Url::decode($sig)))->toBeTrue()
        ->and($claims['aud'])->toBe('https://fcm.googleapis.com')
        ->and($claims['sub'])->toBe('https://vyrobel.test');

    // the message: RFC 8291 — only the device's private key opens it
    $body = (string) $request->getBody();
    $salt = substr($body, 0, 16);
    $idLength = ord($body[20]);
    $serverPoint = substr($body, 21, $idLength);
    $cipher = substr($body, 21 + $idLength);
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$serverPoint;
    $serverKey = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64)."-----END PUBLIC KEY-----\n");
    $shared = openssl_pkey_derive($serverKey, $browserKey, 32);
    $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".Base64Url::decode($p256dh).$serverPoint, Base64Url::decode($auth));
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($cipher, -16));
    expect($plain)->not->toBeFalse();
    $plain = rtrim((string) $plain, "\0");
    expect(substr($plain, -1))->toBe("\x02")
        ->and(substr($plain, 0, -1))->toBe($payload);
    expect(str_contains($body, 'Room 12'))->toBeFalse();   // the push service sees none of it

    // a gone device (410) and a failing push service (500)
    expect($sender->send($device, $payload))->toEqual(new PushSendResult(false, true, 'HTTP 410'))
        ->and($sender->send($device, $payload))->toEqual(new PushSendResult(false, false, 'HTTP 500'));

    // an address outside the push services is never called, whatever the row says
    $device->forceFill(['endpoint' => 'https://169.254.169.254/latest'])->save();
    expect($sender->send($device, $payload))->toEqual(new PushSendResult(false, true, 'not a browser push service'))
        ->and($history)->toHaveCount(3);

    // not set up → nothing is sent
    config(['services.webpush.public_key' => null]);
    expect((new WebPushSender(new GuzzleClient(['handler' => $stack])))->send($device->fresh(), $payload))->toEqual(new PushSendResult(false, false, 'push is not set up'))
        ->and($history)->toHaveCount(3);
});

// ── 7. The keys: made into a pipe only, never replaced; a pair that does not belong together is caught ────────────────────────────
it('makes the key pair only into a pipe, refuses to replace one, and catches a pair that does not belong together', function () {
    config(['services.webpush.public_key' => null, 'services.webpush.private_key' => null]);

    expect(Artisan::call('push:keys'))->toBe(1);                       // no --pipe
    expect(Artisan::call('push:keys', ['--pipe' => true]))->toBe(0);
    [$public, $private] = explode("\n", trim(Artisan::output()));
    config(['services.webpush.public_key' => $public, 'services.webpush.private_key' => $private]);
    expect(WebPushConfig::ready())->toBeTrue()
        ->and(WebPushConfig::pairMatches())->toBeTrue()
        ->and(Artisan::call('push:check'))->toBe(0)
        ->and(Artisan::output())->not->toContain($private);

    expect(Artisan::call('push:keys', ['--pipe' => true]))->toBe(1)    // a pair is set: never replaced
        ->and(Artisan::output())->not->toContain($private);

    $other = VAPID::createVapidKeys();
    config(['services.webpush.private_key' => $other['privateKey']]);   // two halves of two pairs
    expect(WebPushConfig::ready())->toBeTrue()
        ->and(WebPushConfig::pairMatches())->toBeFalse()
        ->and(Artisan::call('push:check'))->toBe(1)
        ->and(Artisan::output())->toContain('not one pair')->not->toContain($other['privateKey']);
});

// ── 8. Push ends where the account's sessions end (DEC-3's reasoning): a password change or reset, and "sign out everywhere else" ──
it('removes every push device on a password change and on signing out every other session, and offers sign-out push-off', function () {
    wpKeys();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Push Ends', 'password' => 'secret-pass-123']);
    $other = operatorUser($s, ['name' => 'Push Stays']);
    wpDevice($user);
    wpDevice($user);
    $kept = wpDevice($other);

    $user->changePasswordTo('a-new-pass-456');   // the shared path: the in-app change AND the emailed reset
    expect(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(PushSubscription::query()->whereKey($kept->id)->exists())->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'user.password_changed')->where('subject_id', $user->id)->latest('id')->first()?->after['push_devices_removed'] ?? null)->toBe(2);

    wpDevice($user);
    $this->actingAs($user->fresh())->post(route('app.profile.sign-out-others'), ['current_password' => 'a-new-pass-456'])->assertRedirect();
    expect(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(PushSubscription::query()->whereKey($kept->id)->exists())->toBeTrue();

    // signing out of THIS browser turns its push off first (the shared behaviours script) — offered only while push is set up
    $this->actingAs($user->fresh())->get('/app/notification-preferences')->assertOk()
        ->assertSee('data-push-signout="'.route('app.push.destroy').'"', false);
    config(['services.webpush.public_key' => null]);
    $this->actingAs($user->fresh())->get('/app/notification-preferences')->assertOk()
        ->assertDontSee('data-push-signout="'.route('app.push.destroy').'"', false);
});

// ── 2026-12-12 (D-PUSH-OWNER, his word) — the owner portal gets the same push ─────────────────────────────────────────────────────────

it('gives the owner portal push: a card, a column, a save, and the gate obeys it — no column without the keys', function () {
    $s = seedScenario(1);
    $owner = ownerRoleUser($s);

    // without the keys: no push box on the owner page, and a save leaves push alone
    $this->actingAs($owner)->get('/owner/notification-preferences')->assertOk()
        ->assertDontSee('[push]', false)
        ->assertDontSee('x-data="vyPush"', false);

    $pair = wpKeys();
    $page = $this->actingAs($owner)->get('/owner/notification-preferences')->assertOk();
    foreach (NotificationPreferences::catalogFor('owner') as $key => $entry) {
        $page->assertSee('name="prefs['.$key.'][push]"', false);
    }
    $page->assertSee('x-data="vyPush"', false)
        ->assertSee($pair['publicKey'])
        ->assertDontSee($pair['privateKey'])
        ->assertSee('/owner/push-devices', false)                 // the owner portal's own routes, never /app's
        ->assertDontSee('/app/push-devices', false)
        ->assertSee('"scope":"\/owner\/"', false);

    $this->actingAs($owner)->post('/owner/notification-preferences', ['prefs' => [
        'statement_ready' => ['in_app' => '1', 'email' => '1'],                  // push absent → off
        'payout_sent' => ['in_app' => '1', 'email' => '1', 'push' => '1'],
    ]])->assertRedirect('/owner/notification-preferences');

    $prefs = app(NotificationPreferences::class);
    expect($prefs->allows($owner, 'statement_ready', 'push'))->toBeFalse()
        ->and($prefs->allows($owner, 'payout_sent', 'push'))->toBeTrue()
        ->and($prefs->allows($owner, 'account_security', 'push'))->toBeTrue()   // always on
        ->and($prefs->allows($owner, 'statement_ready', 'email'))->toBeTrue();  // email untouched by the push column

    // the delivery: an owner event reaches push only with a device switched on
    $notice = wpNotice('payout_sent');
    expect($notice->via($owner))->not->toContain(WebPushChannel::class);
    wpDevice($owner);
    expect($notice->via($owner))->toContain(WebPushChannel::class)
        ->and(wpNotice('statement_ready')->via($owner))->not->toContain(WebPushChannel::class);
});

it('mounts the owner portal its own self-only push routes, refused to a back-office-only person', function () {
    wpKeys();
    wpFake();
    $s = seedScenario(1);
    $owner = ownerRoleUser($s);
    [$p256dh, $auth] = wpBrowser();
    $endpoint = WP_FCM.'owner-'.bin2hex(random_bytes(6));
    $body = ['endpoint' => $endpoint, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth], 'contentEncoding' => 'aes128gcm'];

    $this->actingAs($owner)->postJson('/owner/push-devices', $body)->assertOk()->assertJson(['ok' => true, 'devices' => 1]);
    expect(PushSubscription::query()->where('user_id', $owner->id)->count())->toBe(1);
    $this->actingAs($owner)->postJson('/owner/push-devices/test')->assertOk()->assertJson(['sent' => 1]);
    $this->actingAs($owner)->deleteJson('/owner/push-devices', ['endpoint' => $endpoint])->assertOk()->assertJson(['removed' => true, 'devices' => 0]);

    // ⚠️ a refused request answers the page's script in JSON even when it did not ask for JSON — never a redirect to an HTML page
    //    the script would read as success (JsonErrorRoutes; the owner's three were missing until the suite said so, 2026-12-12)
    foreach ([['post', 'not-a-push-service'], ['delete', '']] as [$verb, $bad]) {
        $this->actingAs($owner)->{$verb}('/owner/push-devices', ['endpoint' => $bad])->assertStatus(422)->assertHeader('Content-Type', 'application/json');
    }

    // a back-office person is not let into the owner portal's routes at all
    $staff = operatorUser($s, ['name' => 'Desk Only']);
    $refused = $this->actingAs($staff)->postJson('/owner/push-devices', $body);
    expect($refused->status())->not->toBe(200);
    expect(PushSubscription::query()->where('user_id', $staff->id)->count())->toBe(0);
});

it('replaces a renewed subscription in place, and never brings back a device removed on purpose', function () {
    wpKeys();
    $s = seedScenario(1);
    $user = operatorUser($s, ['name' => 'Renewing Browser']);
    $other = operatorUser($s, ['name' => 'Someone Else']);
    $body = function (string $endpoint, ?string $replaces = null): array {
        [$p256dh, $auth] = wpBrowser();

        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth], 'contentEncoding' => 'aes128gcm'] + ($replaces !== null ? ['replaces' => $replaces] : []);
    };
    $a = WP_FCM.'renew-a-'.bin2hex(random_bytes(4));
    $b = WP_FCM.'renew-b-'.bin2hex(random_bytes(4));
    $c = WP_FCM.'renew-c-'.bin2hex(random_bytes(4));

    $this->actingAs($user)->postJson('/app/push-devices', $body($a))->assertOk();
    // the browser renewed: B replaces A — one device, the new address
    $this->actingAs($user)->postJson('/app/push-devices', $body($b, PushSubscription::hashOf($a)))->assertOk()->assertJson(['devices' => 1]);
    expect(PushSubscription::query()->where('user_id', $user->id)->pluck('endpoint_hash')->all())->toBe([PushSubscription::hashOf($b)]);

    // B is removed on purpose (a password change, Remove …): a later re-registration naming B is refused and stores nothing
    app(PushDevices::class)->removeEndpoint($user, $b);
    $this->actingAs($user)->postJson('/app/push-devices', $body($c, PushSubscription::hashOf($b)))->assertStatus(410);
    expect(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(0);

    // naming SOMEONE ELSE's device replaces nothing of theirs
    $theirs = wpDevice($other);
    $this->actingAs($user)->postJson('/app/push-devices', $body($c, $theirs->endpoint_hash))->assertStatus(410);
    expect(PushSubscription::query()->whereKey($theirs->id)->exists())->toBeTrue()
        ->and(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(0);

    // a malformed hash is a validation error, never a lookup
    $this->actingAs($user)->postJson('/app/push-devices', $body($c, 'not-a-hash'))->assertStatus(422);
});

it('turns owner push off on sign-out, keeps it alive only for a person with a device, and drops it on the error pages', function () {
    $s = seedScenario(1);
    $owner = ownerRoleUser($s);
    $staff = operatorUser($s, ['name' => 'Keep Alive']);

    // no keys → no sign-out push-off and no keep-alive script
    $this->actingAs($owner)->get('/owner/notification-preferences')->assertOk()
        ->assertDontSee('data-push-signout="', false)->assertDontSee('id="vy-push-sync"', false);   // the attribute (the shared script names it)

    wpKeys();
    $this->actingAs($owner)->get('/owner/notification-preferences')->assertOk()
        ->assertSee('data-push-signout="'.route('owner.push.destroy').'" data-push-scope="/owner/"', false)
        ->assertDontSee('id="vy-push-sync"', false);                      // no device yet: nothing to keep alive
    wpDevice($owner);
    $this->actingAs($owner)->get('/owner/notification-preferences')->assertOk()
        ->assertSee('id="vy-push-sync"', false)
        ->assertSee('"scope":"\/owner\/"', false);

    $this->actingAs($staff)->get('/app/notification-preferences')->assertOk()
        ->assertSee('data-push-scope="/app/"', false)
        ->assertDontSee('id="vy-push-sync"', false);
    wpDevice($staff);
    $this->actingAs($staff)->get('/app/dashboard')->assertOk()->assertSee('id="vy-push-sync"', false);

    // the error pages' sign-out forms drop this browser's push themselves (they sit outside both realms' routes)
    foreach (['suspended-actions', 'owner-portal-off-actions'] as $partial) {
        $html = (string) view('errors.partials.'.$partial, ['otherWorkspaces' => []])->render();
        expect($html)->toContain('data-push-off')->toContain("['/app/', '/owner/']");
    }

    // the service worker: an owner's notification opens the owner portal, and a renewed subscription is made again
    $sw = (string) file_get_contents(public_path('push-sw.js'));
    expect($sw)->toContain("addEventListener('pushsubscriptionchange'")
        ->toContain('self.registration.scope');
});
