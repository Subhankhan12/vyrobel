<?php

declare(strict_types=1);

// Release 2 · C (2026-12-09, his request LIST-2026-12-08 — "Implement and enable OTA channel integrations on the Channels page,
// including Booking.com, Airbnb, Expedia, and Vrbo"; his answer "Build it all, switch on with the key") — Channex. The webhook's
// token and property check, the revision fetched and acknowledged only after it is in, the connect (set up first, the virtual type
// left out, each step skipping what is done, only the token's hash kept), the once-a-day full sync, the real client's refusals and
// its no-price-is-not-for-sale rule, the production binding, the amount parser, the route gate and the allow-list, the read-only
// workspace, and VY-19's four gaps (reschedule, pause, the import notice, the conflicts: seat re-checked, settle once).
// Tests: Release2ChannexTest, Vy19ChannelGapsTest, BookingImportTest, Vy10Vy12EnvSetToolTest.

$chx = 'tests/Feature/Release2ChannexTest.php';
$vy19 = 'tests/Feature/Vy19ChannelGapsTest.php';
$import = 'tests/Feature/BookingImportTest.php';
$env = 'tests/Feature/Vy10Vy12EnvSetToolTest.php';

$webhook = 'app/Http/Controllers/ChannexWebhookController.php';
$channelModel = 'app/Models/Channel.php';
$inbound = 'app/Services/Channex/ChannexInbound.php';
$setup = 'app/Services/Channex/ChannexSetupService.php';
$client = 'app/Services/Channex/ChannexClient.php';
$config = 'app/Support/Channex/ChannexConfig.php';
$revision = 'app/Services/Channex/ChannexBookingRevision.php';
$scope = 'app/Support/Property/PropertyScope.php';
$controller = 'app/Http/Controllers/Operator/ChannelConnectionController.php';
$assignment = 'app/Services/AssignmentService.php';
$listener = 'app/Listeners/EnqueueAriPushOnInventoryChange.php';
$notifications = 'app/Listeners/DispatchNotificationsForDomainEvent.php';
$routes = 'routes/web.php';
$envset = 'ops/host/env-set.php';

$tokenTest = [['file' => $chx, 'filter' => 'takes a webhook only with the channel']];

return [
    // ── the webhook: the channel's own token, about its own property ─────────────────────────────────────────────────────────
    ['id' => 'R2-CHX-M1', 'name' => 'A webhook with no or a wrong token is taken', 'file' => $webhook,
        'old' => '        if (! $channelModel->webhookTokenMatches($request->header(Channel::WEBHOOK_TOKEN_HEADER))) {',
        'new' => '        if (false) {',
        'tests' => $tokenTest],
    ['id' => 'R2-CHX-M2', 'name' => 'A channel with no webhook registered takes any token', 'file' => $channelModel,
        'old' => "        return is_string(\$hash) && strlen(\$hash) === 64 && is_string(\$presented) && \$presented !== ''\n            && hash_equals(\$hash, hash('sha256', \$presented));",
        'new' => "        return \$hash === null || (is_string(\$presented) && hash_equals((string) \$hash, hash('sha256', \$presented)));",
        'tests' => $tokenTest],
    ['id' => 'R2-CHX-M3', 'name' => 'A delivery about another Channex property is taken', 'file' => $webhook,
        'old' => "        if (is_string(\$propertyId) && \$propertyId !== '' && \$propertyId !== (string) \$channelModel->external_property_id) {",
        'new' => '        if (false) {',
        'tests' => $tokenTest],
    ['id' => 'R2-CHX-M4', 'name' => 'A revision of another property is applied', 'file' => $inbound,
        'old' => "        if ((\$revision['property_id'] ?? null) !== null && (string) \$revision['property_id'] !== (string) \$channel->external_property_id) {",
        'new' => '        if (false) {',
        'tests' => [['file' => $chx, 'filter' => 'applies only a revision of its own property']]],

    // ── acknowledge only after the booking is in ─────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-CHX-M5', 'name' => 'A revision is acknowledged before it is imported', 'file' => $inbound,
        'old' => "        \$booking = ChannexBookingRevision::toBooking(\$revision, \$currency);\n",
        'new' => "        \$this->client->acknowledgeRevision((string) (\$revision['id'] ?? \$revisionId));\n        \$booking = ChannexBookingRevision::toBooking(\$revision, \$currency);\n",
        'tests' => [['file' => $chx, 'filter' => 'does not acknowledge a booking that could not be imported']]],

    // ── connecting ───────────────────────────────────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-CHX-M6', 'name' => 'Connecting runs while Channex is not set up', 'file' => $setup,
        'old' => "        if (! ChannexConfig::ready()) {\n            throw new ChannexNotSetUp(ChannexConfig::problems());\n        }",
        'new' => '',
        'tests' => [['file' => $chx, 'filter' => 'refuses to connect, sync or link while Channex is not set up']]],
    ['id' => 'R2-CHX-M7', 'name' => 'A virtual room type is sent to Channex', 'file' => $setup,
        'old' => "->where('is_virtual', false)->orderBy('name')->get();",
        'new' => "->orderBy('name')->get();",
        'tests' => [['file' => $chx, 'filter' => 'connects a property: its twin in Channex']]],
    ['id' => 'R2-CHX-M8', 'name' => 'A connect run again makes a second property in Channex', 'file' => $setup,
        'old' => "        if (\$channel->external_property_id === null || \$channel->external_property_id === '') {\n            \$id = \$this->client->createProperty(",
        'new' => "        if (true) {\n            \$id = \$this->client->createProperty(",
        'tests' => [['file' => $chx, 'filter' => 'finishes a connect that failed half way']]],
    ['id' => 'R2-CHX-M9', 'name' => 'The webhook token is not kept (no channel can prove a delivery)', 'file' => $setup,
        'old' => "            \$channel->forceFill(['webhook_token_hash' => hash('sha256', \$token)])->save();",
        'new' => '',
        'tests' => [['file' => $chx, 'filter' => 'connects a property: its twin in Channex']]],
    ['id' => 'R2-CHX-M10', 'name' => 'Everything is sent again within the day', 'file' => $setup,
        'old' => '        if (is_string($last) && Carbon::parse($last)->gt(Carbon::now()->subHours(self::FULL_SYNC_MIN_HOURS))) {',
        'new' => '        if (false) {',
        'tests' => [['file' => $chx, 'filter' => 'sends everything at most once a day']]],

    // ── the real client and the binding ──────────────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-CHX-M11', 'name' => 'The real client sends while Channex is not set up', 'file' => $client,
        'old' => "        if (! ChannexConfig::ready()) {\n            throw new ChannexNotSetUp(ChannexConfig::problems());\n        }",
        'new' => '',
        'tests' => [['file' => $chx, 'filter' => 'sends Channex what its documentation asks']]],
    ['id' => 'R2-CHX-M12', 'name' => 'A night with no price is sent for sale', 'file' => $client,
        'old' => "            'stop_sell' => \$plan->stopSell || \$plan->priceMinor === null,",
        'new' => "            'stop_sell' => \$plan->stopSell,",
        'tests' => [['file' => $chx, 'filter' => 'sends a night with no price as not for sale']]],
    ['id' => 'R2-CHX-M13', 'name' => 'Any address counts as Channex', 'file' => $config,
        'old' => "        if (self::mode() === null) {\n            \$problems[] = 'CHANNEX_BASE_URL is neither Channex staging nor Channex production';\n        }",
        'new' => '',
        'tests' => [['file' => $chx, 'filter' => 'sends Channex what its documentation asks']]],
    ['id' => 'R2-CHX-M14', 'name' => 'Production binds the practice client', 'file' => $config,
        'old' => "        return ! app()->environment('production') && (bool) config('services.channex.fake', true);",
        'new' => "        return (bool) config('services.channex.fake', true);",
        'tests' => [['file' => $chx, 'filter' => 'binds the real client on production']]],
    ['id' => 'R2-CHX-M15', 'name' => 'An amount with three decimals is read', 'file' => $revision,
        'old' => "preg_match('/^(\\d{1,12})(?:\\.(\\d{1,2}))?\$/', trim(\$value), \$m) !== 1",
        'new' => "preg_match('/^(\\d{1,12})(?:\\.(\\d{1,3}))?\$/', trim(\$value), \$m) !== 1",
        'tests' => [['file' => $chx, 'filter' => 'reads Channex amounts strictly']]],

    // ── who may: the route gate, the allow-list, the read-only workspace ─────────────────────────────────────────────────────
    ['id' => 'R2-CHX-M16', 'name' => 'Staff who do not manage availability change the connection', 'file' => $routes,
        'old' => "    Route::middleware([EnsurePlanFeature::class.':channels', 'can:availability.manage'])->group(function (): void {",
        'new' => "    Route::middleware([EnsurePlanFeature::class.':channels'])->group(function (): void {",
        'tests' => [['file' => $chx, 'filter' => 'keeps every channel control to people who manage availability']]],
    ['id' => 'R2-CHX-M17', 'name' => 'A channel outside the person\'s properties is reached', 'file' => $scope,
        'old' => "        return Channel::query()->whereIn('property_id', \$this->ids())->findOrFail(\$id);",
        'new' => '        return Channel::query()->findOrFail($id);',
        'tests' => [['file' => $chx, 'filter' => 'changes nothing from a read-only workspace']]],
    ['id' => 'R2-CHX-M18', 'name' => 'A property outside the person\'s properties is connected', 'file' => $scope,
        'old' => "        return Property::query()->whereIn('id', \$this->ids())->findOrFail(\$id);",
        'new' => '        return Property::query()->findOrFail($id);',
        'tests' => [['file' => $chx, 'filter' => 'changes nothing from a read-only workspace']]],
    ['id' => 'R2-CHX-M19', 'name' => 'A read-only workspace connects a property', 'file' => $controller,
        'old' => "        return app(OperatorWorkspace::class)->isReadOnly() ? \$this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.read_only')) : null;",
        'new' => '        return null;',
        'tests' => [['file' => $chx, 'filter' => 'changes nothing from a read-only workspace']]],

    // ── VY-19 ────────────────────────────────────────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-CHX-M20', 'name' => 'A reschedule pushes only the new nights (the freed ones stay closed on the OTAs)', 'file' => $listener,
        'old' => "            \$ranges[0]['start_date'] = min(\$ranges[0]['start_date'], CarbonImmutable::parse(\$from['check_in'])->toDateString());",
        'new' => '',
        'tests' => [['file' => $vy19, 'filter' => 'pushes availability when a stay is rescheduled']]],
    ['id' => 'R2-CHX-M21', 'name' => 'A pause pushes nothing', 'file' => $listener,
        'old' => "        'unit.paused',\n        'unit.resumed',\n",
        'new' => '',
        'tests' => [['file' => $vy19, 'filter' => 'pushes when a unit is paused or resumed']]],
    ['id' => 'R2-CHX-M22', 'name' => 'A push already sent is widened instead of a new one queued', 'file' => $listener,
        'old' => "                ->where('status', 'pending')\n                ->where('attempts', 0)\n",
        'new' => '',
        'tests' => [['file' => $vy19, 'filter' => 'pushes availability when a stay is rescheduled']]],
    ['id' => 'R2-CHX-M23', 'name' => 'An imported booking tells nobody', 'file' => $notifications,
        'old' => "            \$this->toOperators(\$orgId, new NewBookingNotification(\$reservation));\n            foreach (\$this->ownersOfReservation(\$reservation) as [\$owner, \$unit]) {",
        'new' => '            foreach ($this->ownersOfReservation($reservation) as [$owner, $unit]) {',
        'tests' => [['file' => $chx, 'filter' => 'imports a Channex booking with its OTA']]],
    ['id' => 'R2-CHX-M24', 'name' => 'An overbooked channel booking alerts nobody', 'file' => $notifications,
        'old' => "        if (\$conflicts > 0) {\n            \$this->toOperators(\$orgId, new OverbookingConflictNotification(\$reservation, \$conflicts));",
        'new' => "        if (false) {\n            \$this->toOperators(\$orgId, new OverbookingConflictNotification(\$reservation, \$conflicts));",
        'tests' => [['file' => $vy19, 'filter' => 'tells the staff about an overbooked channel booking']]],
    ['id' => 'R2-CHX-M25', 'name' => 'A conflict is seated in a unit someone is already in', 'file' => $assignment,
        'old' => '            $this->assertUnitFree($unitId, $checkIn, $checkOut, (string) $reservationUnit->getKey());   // Level B',
        'new' => '',
        'tests' => [['file' => $vy19, 'filter' => 'tells the staff about an overbooked channel booking']]],

    // ── the settings tool ────────────────────────────────────────────────────────────────────────────────────────────────────
    ['id' => 'R2-CHX-M26', 'name' => 'The Channex address may be any host', 'file' => $envset,
        'old' => "            'CHANNEX_BASE_URL' => in_array(\$value, ['https://staging.channex.io/api/v1', 'https://app.channex.io/api/v1'], true),",
        'new' => "            'CHANNEX_BASE_URL' => true,",
        'tests' => [['file' => $env, 'filter' => 'the Channex key arrives on standard input only']]],
    ['id' => 'R2-CHX-M27', 'name' => 'A Channex key of any shape is written', 'file' => $envset,
        'old' => "        if (\$key === 'CHANNEX_API_KEY' && preg_match(",
        'new' => '        if (false && preg_match(',
        'tests' => [['file' => $env, 'filter' => 'the Channex key arrives on standard input only']]],
];
