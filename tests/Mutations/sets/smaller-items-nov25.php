<?php

declare(strict_types=1);

// Mutation set smaller-items-nov25 — run with `php tests/Mutations/run.php --set=smaller-items-nov25`. The smaller items of 2026-11-25
// (his "fix all these"): each row removes ONE new guard and names the test aimed at it. See tests/Mutations/run.php.
// ⚠️ Not here, proven by measurement instead: the guest sign-in card's CSS (a browser at 320/375/414/1280 px), the release tool's ._ drop
//    (its own first run on the host prints the count), the converter drivers' refusal (run against core/: 6 pages refused, exit 5).

$n = 'tests/Feature/Vy05NeighboursPropertyScopeTest.php';
$p = 'tests/Feature/Vy03PauseAndDeleteCapacityTest.php';

return [
    // ── D-VY05-NEIGHBOURS ────────────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M1', 'name' => 'threads not scoped', 'file' => 'app/Support/Property/PropertyScope.php',
        'old' => "        \$query = MessageThread::query();\n        if (! \$this->limited()) {", 'new' => "        \$query = MessageThread::query();\n        if (true) {",
        'tests' => [['file' => $n, 'filter' => 'cannot open, answer or link']]],
    ['id' => 'SM-M2', 'name' => 'reviews not scoped', 'file' => 'app/Support/Property/PropertyScope.php',
        'old' => "        if (! \$this->limited()) {\n            return Review::query();", 'new' => "        if (true) {\n            return Review::query();",
        'tests' => [['file' => $n, 'filter' => 'see or moderate']]],
    ['id' => 'SM-M3', 'name' => 'group not scoped', 'file' => 'app/Support/Property/PropertyScope.php',
        'old' => "        return Group::query()->whereIn('property_id', \$this->ids())->find(\$id);", 'new' => '        return Group::query()->find($id);',
        'tests' => [['file' => $n, 'filter' => 'finds a group booking']]],
    ['id' => 'SM-M4', 'name' => 'start with any guest', 'file' => 'app/Http/Controllers/Operator/InboxActionController.php',
        'old' => "abort_if(\$scope->limited() && ! \$scope->reservations()->where('lead_guest_id', \$guest->getKey())->exists(), 404);", 'new' => 'abort_if(false, 404);',
        'tests' => [['file' => $n, 'filter' => 'cannot start a conversation']]],
    ['id' => 'SM-M5', 'name' => 'link any booking', 'file' => 'app/Http/Controllers/Operator/InboxActionController.php',
        'old' => "            app(PropertyScope::class)->reservation((string) \$validated['reservation_id']);", 'new' => '',
        'tests' => [['file' => $n, 'filter' => 'cannot open, answer or link']]],
    // ── D-VY17-SIGNIN ────────────────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M6', 'name' => 'first record, whatever the password', 'file' => 'app/Auth/GuestUserProvider.php',
        'old' => "if (is_string(\$password) && \$password !== '' && \$candidates->count() > 1) {", 'new' => 'if (false) {',
        'tests' => [['file' => 'tests/Feature/Vy17GuestSignInAcrossOrganisationsTest.php', 'filter' => 'whose password matches']]],
    // ── D-STOREFRONT-MAXPRICE-TOTAL ──────────────────────────────────────────────────────────────────
    ['id' => 'SM-M7', 'name' => 'cap on the stay total again', 'file' => 'app/Http/Controllers/BookingEngineController.php',
        'old' => "if (\$maxPrice !== null && (int) \$room['per_night_minor'] > \$maxPrice * 100) {", 'new' => "if (\$maxPrice !== null && (int) \$room['grand_total_minor'] > \$maxPrice * 100) {",
        'tests' => [['file' => 'tests/Feature/StorefrontMaxPricePerNightTest.php', 'filter' => 'NIGHTLY price is under the cap']]],
    // ── D-VY23-DEPOSIT-WALLET ────────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M8', 'name' => 'full deposit = the credited one', 'file' => 'app/Http/Controllers/BookingEngineController.php',
        'old' => "StorefrontPayment::depositMinor(\$grandMinor, \$depositPercent), \$currency)", 'new' => "StorefrontPayment::depositMinor(max(0, \$grandMinor - \$applyMinor), \$depositPercent), \$currency)",
        'tests' => [['file' => 'tests/Feature/Vy23DepositWalletTest.php', 'filter' => 'BOTH deposit figures']]],
    // ── D-VY27-CHECKIN ───────────────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M9', 'name' => 'check-in ignores the inspection rule', 'file' => 'app/Actions/Reservations/CheckInReservation.php',
        'old' => "} elseif (\$inspectionFirst && (string) \$unit->housekeeping_status !== 'inspected') {", 'new' => '} elseif (false) {',
        'tests' => [['file' => 'tests/Feature/Vy27CheckInNeedsInspectionTest.php', 'filter' => 'marked only']]],
    // ── D-VY26-OTA-NOSHOW ────────────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M10', 'name' => 'channel bookings marked too', 'file' => 'app/Console/Commands/MarkNoShows.php',
        'old' => "                    ->where('source', '!=', 'ota')\n", 'new' => '',
        'tests' => [['file' => 'tests/Feature/Vy26StatementsAndNoShowsAutomatedTest.php', 'filter' => 'CHANNEL']]],
    // ── D-VY34-UNIT-REQUEST-PHOTOS ───────────────────────────────────────────────────────────────────
    ['id' => 'SM-M11', 'name' => 'request photo for any back-office role', 'file' => 'app/Support/Media/OperationsPhotos.php',
        'old' => "            self::UNIT_REQUEST_COLLECTION => Gate::allows('units.view')", 'new' => '            self::UNIT_REQUEST_COLLECTION => true',
        'tests' => [['file' => 'tests/Feature/Vy34UnitRequestPhotosArePrivateTest.php', 'filter' => 'ALLOW only who may see']]],
    ['id' => 'SM-M12', 'name' => '/media serves request photos again', 'file' => 'app/Http/Controllers/PublicMediaController.php',
        'old' => "public const SERVED_DIRECTORIES = ['room-photos', 'demo-photos', 'brand-logos', 'avatars'];", 'new' => "public const SERVED_DIRECTORIES = ['room-photos', 'demo-photos', 'brand-logos', 'avatars', 'unit-request-photos'];",
        'tests' => [['file' => 'tests/Feature/Vy34UnitRequestPhotosArePrivateTest.php', 'filter' => 'on the PRIVATE disk']]],
    ['id' => 'SM-M13', 'name' => 'uploads on the public disk again', 'file' => 'app/Http/Controllers/Owner/OwnerUnitRequestController.php',
        'old' => '    private const DISK = OperationsPhotos::DISK;', 'new' => "    private const DISK = 'public';",
        'tests' => [['file' => 'tests/Feature/OwnerUnitRequestTest.php', 'filter' => 'RICH request']]],
    // ── D-HEARTBEAT-URL-IN-LOG ───────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M14', 'name' => 'ping failure logged with its URL', 'file' => 'app/Support/Ops/HeartbeatPingFailure.php',
        'old' => "        Log::warning('ops.heartbeat_ping_failed', ['error' => \$e::class]);\n\n        return false;", 'new' => '        return null;',
        'tests' => [['file' => 'tests/Feature/HeartbeatPingUrlNeverLoggedTest.php', 'filter' => 'appears nowhere in the log']]],
    // ── D-VY03-NOT-EXAMINED ──────────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M15', 'name' => 'single pause not checked', 'file' => 'app/Services/OwnerUnitStatusService.php',
        'old' => "            if (! \$active) {\n                \$this->assertPauseLeavesRooms(\$unit);\n            }\n            \$unit->forceFill(['is_active' => \$active])->save();\n            \$this->recompute(",
        'new' => "            \$unit->forceFill(['is_active' => \$active])->save();\n            \$this->recompute(",
        'tests' => [['file' => $p, 'filter' => 'pausing the EMPTY room']]],
    ['id' => 'SM-M16', 'name' => 'bulk pause not checked', 'file' => 'app/Services/OwnerUnitStatusService.php',
        'old' => "                    \$this->assertPauseLeavesRooms(\$unit);   // ⚠️ D-VY03 — one that would oversell rolls the WHOLE selection back", 'new' => '',
        'tests' => [['file' => $p, 'filter' => 'bulk pause']]],
    ['id' => 'SM-M17', 'name' => 'delete not checked', 'file' => 'app/Http/Controllers/Operator/InventoryActionController.php',
        'old' => "            if (\$impact['nights'] > 0) {\n                \$oversell = \$impact;", 'new' => "            if (false) {\n                \$oversell = \$impact;",
        'tests' => [['file' => $p, 'filter' => 'deleting the EMPTY room']]],
    ['id' => 'SM-M18', 'name' => 'a paused room\'s own stays still counted', 'file' => 'app/Support/Inventory/RoomCapacity.php',
        'old' => "            \$bookings = \$n['bookings'] - (\$staysOnUnit[\$night] ?? 0);         // its own stays keep it: they stop counting against the rest",
        'new' => "            \$bookings = \$n['bookings'];",
        'tests' => [['file' => $p, 'filter' => 'carries its OWN stay']]],
    // ── D-TEAMCHAT-FILE-PUBLIC-DIRECTIVE ─────────────────────────────────────────────────────────────
    ['id' => 'SM-M19', 'name' => 'team chat file public again', 'file' => 'app/Support/TeamChat/TeamChatFiles.php',
        'old' => "        \$response->setPrivate();\n        \$response->headers->addCacheControlDirective('no-store');\n\n        return \$response;",
        'new' => "        \$response->headers->addCacheControlDirective('no-store');\n\n        return \$response;",
        'tests' => [['file' => 'tests/Feature/TeamChatTest.php', 'filter' => 'files']]],
    // ── D-ENV-BACKUPS-ACCUMULATE ─────────────────────────────────────────────────────────────────────
    ['id' => 'SM-M20', 'name' => 'every .env copy kept', 'file' => 'ops/host/env-set.php',
        'old' => 'foreach (array_slice($mine, KEEP_COPIES) as $old) {', 'new' => 'foreach ([] as $old) {',
        'tests' => [['file' => 'tests/Feature/Vy10Vy12EnvSetToolTest.php', 'filter' => 'newest 10']]],
];
