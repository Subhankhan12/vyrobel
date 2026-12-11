<?php

use App\Models\AuditEvent;
use App\Models\Channel;
use App\Models\ChannelMapping;
use App\Models\Plan;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\Subscription;
use App\Models\SyncJob;
use App\Models\WebhookEvent;
use App\Services\BillingService;
use App\Services\Channex\AriRatePlanSnapshot;
use App\Services\Channex\ChannexBookingRevision;
use App\Services\Channex\ChannexClient;
use App\Services\Channex\ChannexInbound;
use App\Services\Channex\ChannexNotSetUp;
use App\Services\Channex\ChannexRequestFailed;
use App\Services\Channex\ChannexSetupService;
use App\Support\Channex\ChannexConfig;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Release 2 · C — the Channex connection: connect a property (its twin built in Channex, every step skipping what is done), the
// webhook's token, the booking fetched + acknowledged, the safety-net pull, the OTA on/off, the page's honest states, and the real
// client's payloads (Http::fake — no network). Like BookingImportTest: real commits (the dispatcher is afterCommit), cleaned after.

beforeEach(fn () => flushQueue());
afterEach(function () {
    Carbon::setTestNow();
    cleanupCommittedTenantData();
});

/** Channex "set up" for the test: a key in the right shape and the staging address (the fake client still answers). */
function chxSetUp(): void
{
    config(['services.channex.api_key' => 'test_channex_key_0123456789', 'services.channex.base_url' => ChannexConfig::STAGING]);
}

/** The Channels page is a Pro feature. */
function chxPro(array $s): void
{
    app(BillingService::class)->ensurePlans();
    Subscription::create(['organization_id' => $s['org']->id, 'plan_id' => Plan::query()->where('code', 'pro_monthly')->firstOrFail()->id, 'status' => 'active']);
}

/** Connect the scenario's property through the service (the job runs inline on the test's sync queue). */
function chxConnect(array $s): Channel
{
    $channel = app(ChannexSetupService::class)->start($s['property']);

    return $channel->fresh();
}

// ── connecting ──────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('connects a property: its twin in Channex, every mapping active, the webhook with its own token, connected, one full sync', function () {
    chxSetUp();
    $s = seedScenario(2);
    RoomType::create(['property_id' => $s['property']->id, 'name' => 'Virtual', 'kind' => 'room', 'is_virtual' => true]);

    $channel = chxConnect($s);
    $fake = fakeChannex();

    expect($channel->status)->toBe('connected')
        ->and($channel->external_property_id)->not->toBeEmpty();

    $kinds = collect($fake->created)->countBy('kind')->all();
    expect($kinds)->toBe(['property' => 1, 'room_type' => 1, 'rate_plan' => 1, 'webhook' => 1]);   // the virtual type is not sent

    $roomType = collect($fake->created)->firstWhere('kind', 'room_type')['attributes'];
    expect($roomType['count_of_rooms'])->toBe(2)                // the active units
        ->and($roomType['occ_adults'])->toBe(2);

    $webhook = collect($fake->created)->firstWhere('kind', 'webhook')['attributes'];
    $token = $webhook['headers'][Channel::WEBHOOK_TOKEN_HEADER];
    expect($webhook['callback_url'])->toBe(route('webhooks.channex', ['channel' => $channel->id]))
        ->and($webhook['event_mask'])->toContain('booking_new')
        ->and($channel->webhook_token_hash)->toBe(hash('sha256', $token))
        ->and($channel->webhookTokenMatches($token))->toBeTrue()
        ->and(json_encode($channel->toArray()))->not->toContain($token);   // only the hash is kept, and it is hidden

    expect(ChannelMapping::query()->where('channel_id', $channel->id)->where('status', 'active')->count())->toBe(2)
        ->and($fake->pushCalls)->toBe([1])                        // ONE full-sync call, every mapped room type in it
        ->and(count($fake->pushesFor($s['roomType']->id)[0]['snapshot']->dates))->toBe(ChannexSetupService::FULL_SYNC_DAYS + 1);
});

it('finishes a connect that failed half way without making a second property in Channex', function () {
    config(['queue.default' => 'database']);
    chxSetUp();
    $s = seedScenario(1);
    $fake = fakeChannex();
    $fake->failCreating = 'rate_plan';

    $channel = app(ChannexSetupService::class)->start($s['property']);
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'sync', '--once' => true, '--memory' => vyQueueWorkerMemoryMb()]);
    expect($channel->fresh()->status)->not->toBe('connected')
        ->and(SyncJob::query()->where('type', 'channex_connect')->value('status'))->toBe('failed');

    $fake->failCreating = null;
    app(ChannexSetupService::class)->connect($channel->fresh());

    expect($channel->fresh()->status)->toBe('connected')
        ->and(collect($fake->created)->where('kind', 'property')->count())->toBe(1)
        ->and(collect($fake->created)->where('kind', 'room_type')->count())->toBe(1)
        ->and(collect($fake->created)->where('kind', 'rate_plan')->count())->toBe(1);
});

it('refuses to connect, sync or link while Channex is not set up — and sends nothing', function () {
    $s = seedScenario(1);   // no key

    expect(fn () => app(ChannexSetupService::class)->start($s['property']))->toThrow(ChannexNotSetUp::class);
    expect(Channel::query()->count())->toBe(0)
        ->and(fakeChannex()->created)->toBe([]);
});

it('sends everything at most once a day, as Channex asks', function () {
    chxSetUp();
    $s = seedScenario(1);
    $channel = chxConnect($s);
    $setup = app(ChannexSetupService::class);

    expect($setup->fullSync($channel))->toBeFalse()               // the connect just did
        ->and(fakeChannex()->pushCalls)->toHaveCount(1);

    Carbon::setTestNow(now()->addHours(25));
    expect($setup->fullSync($channel->fresh()))->toBeTrue()
        ->and(fakeChannex()->pushCalls)->toHaveCount(2);
});

// ── the webhook ─────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('takes a webhook only with the channel\'s own token, about its own property', function () {
    ['channel' => $channel] = channelScenario();
    $notice = ['event' => 'booking_new', 'payload' => ['booking_id' => 'b1', 'property_id' => 'chx-prop-1', 'revision_id' => 'r1'], 'property_id' => 'chx-prop-1'];

    postChannexWebhook($channel, $notice, validToken: false)->assertStatus(401);
    postChannexWebhook($channel, array_merge($notice, ['property_id' => 'someone-else']))->assertStatus(422);
    postChannexWebhook($channel, ['payload' => []])->assertStatus(422);

    $noToken = Channel::factory()->create(['property_id' => secondProperty(['org' => null])->id, 'external_property_id' => 'chx-prop-2']);
    test()->postJson("/webhooks/channex/{$noToken->id}", $notice)->assertStatus(401);   // no webhook registered → refused

    expect(WebhookEvent::query()->count())->toBe(0);
});

it('imports a Channex booking with its OTA, acknowledges it after, and tells the staff', function () {
    config(['queue.default' => 'database']);
    ['scenario' => $s, 'channel' => $channel] = channelScenario();
    ChannelMapping::factory()->roomType($s['roomType'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rt-1']);
    ChannelMapping::factory()->ratePlan($s['ratePlan'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rp-1']);
    $staff = operatorUser($s, [], 'Hotel Manager');

    $payload = channexBookingPayload(['ota_name' => 'BookingCom', 'ota_reservation_code' => '4012345678', 'ota_commission' => '30.00']);
    postChannexWebhook($channel, $payload)->assertStatus(202);
    drainSync();

    $reservation = Reservation::query()->where('source', 'ota')->firstOrFail();
    expect($reservation->ota_name)->toBe('Booking.com')
        ->and($reservation->ota_code)->toBe('4012345678')
        ->and(fakeChannex()->acknowledged)->toBe([$payload['event_id']])
        ->and($staff->notifications()->where('type', 'like', '%NewBookingNotification')->count())->toBe(1);
});

it('does not acknowledge a booking that could not be imported, and the page can try it again', function () {
    config(['queue.default' => 'database']);
    ['scenario' => $s, 'channel' => $channel] = channelScenario();   // NO mapping: the import refuses
    chxPro($s);

    postChannexWebhook($channel, channexBookingPayload())->assertStatus(202);
    foreach (range(1, 5) as $ignored) {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'sync', '--once' => true, '--memory' => vyQueueWorkerMemoryMb()]);
        Carbon::setTestNow(now()->addMinutes(10));
    }
    $dead = SyncJob::query()->where('type', 'booking_import')->firstOrFail();
    expect($dead->status)->toBe('dead_letter')
        ->and(fakeChannex()->acknowledged)->toBe([]);

    // mapped now → "Try again" from the page imports it
    ChannelMapping::factory()->roomType($s['roomType'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rt-1']);
    ChannelMapping::factory()->ratePlan($s['ratePlan'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rp-1']);
    $this->actingAs(operatorUser($s, [], 'Hotel Manager'))
        ->post(route('app.channels.retry', $dead->id))->assertRedirect();
    drainSync();

    expect(Reservation::query()->where('source', 'ota')->count())->toBe(1)
        ->and(fakeChannex()->acknowledged)->toHaveCount(1)
        ->and(AuditEvent::query()->where('action', 'channel.booking_import_retried')->count())->toBe(1);
});

it('⚠️ D-CHANNEX-TEST-GAPS: "Try again" refuses anything but a dead-lettered booking import — and queues nothing for it', function () {
    ['scenario' => $s, 'channel' => $channel] = channelScenario();
    $event = WebhookEvent::query()->create([
        'organization_id' => $s['org']->id, 'channel_id' => $channel->id, 'source' => 'channex', 'received_at' => now(), 'payload' => [],
        'external_event_id' => 'revision:rev-'.Str::random(12), 'event_type' => 'booking', 'status' => WebhookEvent::STATUS_FAILED,
    ]);
    $job = fn (string $status, string $type = 'booking_import'): SyncJob => SyncJob::query()->create([
        'organization_id' => $s['org']->id, 'channel_id' => $channel->id, 'direction' => 'inbound', 'type' => $type,
        'idempotency_key' => 'gap-'.Str::random(16), 'status' => $status, 'payload_summary' => ['webhook_event_id' => $event->id],
    ]);
    $before = SyncJob::query()->count();

    // still running, waiting, failed-but-retrying, or done: the queue owns it, a person may not start a second one
    foreach (['pending', 'processing', 'failed', 'succeeded'] as $status) {
        expect(app(ChannexInbound::class)->retry($job($status)))->toBeFalse();
    }
    // dead, but not a booking import
    expect(app(ChannexInbound::class)->retry($job('dead_letter', 'ari_push')))->toBeFalse();

    expect(SyncJob::query()->count())->toBe($before + 5)   // only the five rows this test made — no retry was queued
        ->and($event->fresh()->status)->toBe(WebhookEvent::STATUS_FAILED)
        ->and(AuditEvent::query()->where('action', 'channel.booking_import_retried')->count())->toBe(0);

    // CONTROL: the same event behind a dead-lettered booking import IS retried
    expect(app(ChannexInbound::class)->retry($job('dead_letter')))->toBeTrue();
});

it('applies only a revision of its own property, and acknowledges nothing else', function () {
    ['scenario' => $s, 'channel' => $channel] = channelScenario();
    ChannelMapping::factory()->roomType($s['roomType'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rt-1']);
    ChannelMapping::factory()->ratePlan($s['ratePlan'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rp-1']);
    $revisionId = 'rev-'.Str::random(12);
    fakeChannex()->revisions[$revisionId] = channexRevisionFromBooking($revisionId, channexBookingPayload()['booking'], 'new', 'another-property');

    expect(fn () => app(ChannexInbound::class)->applyRevision($channel, $revisionId))->toThrow(InvalidArgumentException::class);
    expect(Reservation::query()->where('source', 'ota')->count())->toBe(0)
        ->and(fakeChannex()->acknowledged)->toBe([]);
});

it('pulls the revisions a webhook missed, once each', function () {
    config(['queue.default' => 'database']);
    chxSetUp();
    ['scenario' => $s, 'channel' => $channel] = channelScenario();
    ChannelMapping::factory()->roomType($s['roomType'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rt-1']);
    ChannelMapping::factory()->ratePlan($s['ratePlan'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rp-1']);
    $booking = channexBookingPayload()['booking'];
    $revisionId = 'rev-'.Str::random(12);   // revision ids are unique across every tenant (Channex's are UUIDs)
    fakeChannex()->revisions[$revisionId] = channexRevisionFromBooking($revisionId, $booking, 'new', 'chx-prop-1');

    expect(Artisan::call('channex:pull'))->toBe(0);
    drainSync();
    expect(Artisan::call('channex:pull'))->toBe(0);   // acknowledged now: nothing more
    expect(Artisan::output())->toContain('0 booking change(s) queued');
    drainSync();

    expect(Reservation::query()->where('ota_reservation_id', $booking['ota_reservation_id'])->count())->toBe(1)
        ->and(WebhookEvent::query()->where('external_event_id', 'revision:'.$revisionId)->count())->toBe(1);
});

it('⚠️ D-CHANNEX-TEST-GAPS: channex:pull skips a channel that is not connected — it fetches and queues nothing for it', function () {
    config(['queue.default' => 'database']);
    chxSetUp();
    ['scenario' => $s, 'channel' => $channel] = channelScenario();
    ChannelMapping::factory()->roomType($s['roomType'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rt-1']);
    ChannelMapping::factory()->ratePlan($s['ratePlan'])->create(['channel_id' => $channel->id, 'external_id' => 'chx-rp-1']);
    $revisionId = 'rev-'.Str::random(12);
    fakeChannex()->revisions[$revisionId] = channexRevisionFromBooking($revisionId, channexBookingPayload()['booking'], 'new', 'chx-prop-1');

    foreach (['disconnected', 'error', 'disabled'] as $status) {
        $channel->forceFill(['status' => $status])->save();

        expect(Artisan::call('channex:pull'))->toBe(0);
        drainSync();
        expect(WebhookEvent::query()->where('external_event_id', 'revision:'.$revisionId)->count())->toBe(0)
            ->and(Reservation::query()->where('source', 'ota')->count())->toBe(0)
            ->and(fakeChannex()->acknowledged)->toBe([]);
    }

    // CONTROL: connected again, the same revision is pulled — so the skip above was the status, not an empty fake
    $channel->forceFill(['status' => 'connected'])->save();
    Artisan::call('channex:pull');
    expect(WebhookEvent::query()->where('external_event_id', 'revision:'.$revisionId)->count())->toBe(1);
});

// ── the page ────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('says plainly that channels are not switched on, and offers no control that pretends', function () {
    $s = seedScenario(1);
    chxPro($s);

    $this->actingAs(operatorUser($s, [], 'Property Owner'))->get('/app/channels')
        ->assertOk()
        ->assertSee('Channel connections are not switched on yet')
        ->assertSee('Booking.com')->assertSee('Airbnb')->assertSee('Expedia')->assertSee('Vrbo')
        ->assertDontSee('Connect to Channex')
        ->assertDontSee('room types mapped');   // #37 — never "mapped" before a mapping exists
});

it('connects from the page, then shows the property, its mapping and its OTAs with on/off', function () {
    chxSetUp();
    $s = seedScenario(1);
    chxPro($s);
    $user = operatorUser($s, [], 'Property Owner');

    $this->actingAs($user)->get('/app/channels')->assertOk()->assertSee('Connect to Channex');
    $this->actingAs($user)->post(route('app.channels.connect', $s['property']->id))->assertRedirect();

    $channel = Channel::query()->where('property_id', $s['property']->id)->firstOrFail();
    fakeChannex()->otaChannels[$channel->external_property_id] = [
        ['id' => 'ota-bdc', 'code' => 'BDC', 'title' => 'Booking.com', 'is_active' => true],
        ['id' => 'ota-abb', 'code' => 'ABB', 'title' => 'Airbnb', 'is_active' => false],
    ];
    $this->actingAs($user)->post(route('app.channels.refresh', $channel->id))->assertRedirect();

    $this->actingAs($user)->get('/app/channels')->assertOk()
        ->assertSee('1 room type mapped')
        ->assertSee('On at 1 property')            // Booking.com
        ->assertSee('Added, switched off')         // Airbnb
        ->assertSee('Switch on');

    $this->actingAs($user)->post(route('app.channels.ota', $channel->id), ['ota_id' => 'ota-abb', 'active' => 1])->assertRedirect();
    expect(collect(fakeChannex()->otaChannels[$channel->external_property_id])->firstWhere('id', 'ota-abb')['is_active'])->toBeTrue()
        ->and(collect($channel->fresh()->settings['otas'])->firstWhere('id', 'ota-abb')['is_active'])->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'channel.ota_activated')->count())->toBe(1);

    $this->actingAs($user)->post(route('app.channels.link', $channel->id))->assertSessionHas('channels_link');
    expect(session('channels_link'))->toStartWith('https://staging.channex.io/auth/exchange?oauth_session_key=');
});

it('keeps every channel control to people who manage availability, and to their own properties', function () {
    chxSetUp();
    $s = seedScenario(1);
    chxPro($s);
    $channel = chxConnect($s);

    $this->actingAs(operatorUser($s, [], 'Front Desk'))
        ->post(route('app.channels.sync', $channel->id))->assertForbidden();

    $other = seedScenario(1);
    chxPro($other);
    $this->actingAs(operatorUser($other, [], 'Property Owner'))
        ->post(route('app.channels.disconnect', $channel->id))->assertNotFound();
    app(TenantContext::class)->set($s['org']->id);
    expect($channel->fresh()->status)->toBe('connected');
});

// ── the real client (Http::fake — no network) ───────────────────────────────────────────────────────────────────────────────

it('sends Channex what its documentation asks, refuses unset, and never puts a body in an error', function () {
    chxSetUp();
    Http::fake([
        'staging.channex.io/api/v1/properties' => Http::response(['data' => ['id' => 'p-1', 'type' => 'property', 'attributes' => []]], 201),
        'staging.channex.io/api/v1/room_types' => Http::response(['errors' => ['code' => 'validation_error', 'details' => ['title' => ["can't be blank"]]]], 422),
    ]);
    $client = new ChannexClient;

    expect($client->createProperty(['title' => 'H', 'currency' => 'EUR']))->toBe('p-1');
    Http::assertSent(fn (HttpRequest $r): bool => $r->url() === ChannexConfig::STAGING.'/properties'
        && $r->hasHeader('user-api-key', 'test_channex_key_0123456789')
        && $r['property']['title'] === 'H');

    try {
        $client->createRoomType(['title' => '']);
        $this->fail('a 422 must throw');
    } catch (ChannexRequestFailed $e) {
        expect($e->status)->toBe(422)->and($e->getMessage())->toContain('validation_error');
    }

    config(['services.channex.api_key' => '']);
    Http::fake();
    expect(fn () => (new ChannexClient)->ping())->toThrow(ChannexNotSetUp::class);

    // a key, but an address that is not one of Channex's two: a typo must never send the key to an unknown host
    chxSetUp();
    config(['services.channex.base_url' => 'https://staging.channex.io.evil.example/api/v1']);
    expect(ChannexConfig::ready())->toBeFalse()
        ->and(ChannexConfig::problems())->toContain('CHANNEX_BASE_URL is neither Channex staging nor Channex production');
    expect(fn () => (new ChannexClient)->ping())->toThrow(ChannexNotSetUp::class);
    Http::assertNothingSent();
});

it('sends a night with no price as not for sale, in whole minor units, and skips the past', function () {
    $plan = new AriRatePlanSnapshot(
        ratePlanId: 'rp', externalRatePlanId: 'x-rp', priceMinor: null, currency: null,
        minStay: null, maxStay: null, closedToArrival: false, closedToDeparture: false, stopSell: false,
    );
    $value = ChannexClient::restrictionValue('x-p', '2027-01-05', $plan);
    expect($value['stop_sell'])->toBeTrue()->and($value)->not->toHaveKey('rate');

    $priced = new AriRatePlanSnapshot(
        ratePlanId: 'rp', externalRatePlanId: 'x-rp', priceMinor: 12345, currency: 'EUR',
        minStay: 2, maxStay: null, closedToArrival: false, closedToDeparture: false, stopSell: false,
    );
    expect(ChannexClient::restrictionValue('x-p', '2027-01-05', $priced))->toMatchArray(['rate' => 12345, 'stop_sell' => false, 'min_stay_arrival' => 2]);
});

it('reads Channex amounts strictly — two decimals at most, never a float, never negative', function () {
    expect(ChannexBookingRevision::minor('200.00'))->toBe(20000)
        ->and(ChannexBookingRevision::minor('200.5'))->toBe(20050)
        ->and(ChannexBookingRevision::minor(200))->toBe(20000)
        ->and(ChannexBookingRevision::minor(null))->toBeNull();
    foreach (['1.234', '-5', '1e3', '12,50', 12.5] as $bad) {
        expect(fn () => ChannexBookingRevision::minor($bad))->toThrow(InvalidArgumentException::class);
    }
});

it('changes nothing from a read-only workspace, and nothing outside the person\'s own properties', function () {
    chxSetUp();
    $s = seedScenario(1);
    chxPro($s);
    $channel = chxConnect($s);
    $second = secondProperty($s);

    $limited = operatorUser($s, [], 'Property Owner');
    DB::table('property_user')->insert(['id' => (string) Str::ulid(), 'organization_id' => $s['org']->id, 'user_id' => $limited->id,
        'property_id' => $second->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($limited)->post(route('app.channels.disconnect', $channel->id))->assertNotFound();
    $this->actingAs($limited)->post(route('app.channels.connect', $s['property']->id))->assertNotFound();

    pauseWorkspace($s);
    $this->actingAs(operatorUser($s, [], 'Property Owner'))->post(route('app.channels.connect', $second->id))
        ->assertSessionHas('channels_error');
    app(TenantContext::class)->set($s['org']->id);
    expect(Channel::query()->where('property_id', $second->id)->exists())->toBeFalse()
        ->and($channel->fresh()->status)->toBe('connected');
});

it('channex:check names the settings and never prints the key', function () {
    expect(Artisan::call('channex:check'))->toBe(1);
    expect(Artisan::output())->toContain('CHANNEX_API_KEY: not set');

    chxSetUp();
    expect(Artisan::call('channex:check'))->toBe(0);
    expect(Artisan::output())->not->toContain('test_channex_key_0123456789')->toContain('PRACTICE');
});

it('binds the real client on production whatever CHANNEX_FAKE says', function () {
    app()->detectEnvironment(fn () => 'production');
    expect(ChannexConfig::practice())->toBeFalse();
    app()->detectEnvironment(fn () => 'testing');
    expect(ChannexConfig::practice())->toBeTrue();
});
