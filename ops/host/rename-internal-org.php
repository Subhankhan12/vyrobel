<?php

// Run on the host, from inside a release:   php ops/host/rename-internal-org.php "<exact current name>" "<new name>" "<reason>"
//
// 2026-12-12 — his word (asked and answered that day): rename the protected internal workspace "Vyrobel Internal — TEST TENANT
// (not a customer)" to "Vyrobel Internal", because every email it sends prints its name ("Remove all internal testing references
// … from email subject lines, headings, body content"). It stays internal (`is_internal`) and locked (`lifecycle_lock`) — the
// label in its name was never what protected it.
//
// ⚠️ IDENTIFIERS ARE READ, NEVER GUESSED. It refuses — writing nothing — unless EXACTLY ONE organisation has the current name, that
//    organisation is marked internal, and NO organisation already has the new name. It changes the name and nothing else, writes an
//    append-only ledger row with the reason (actor: CLI), and reads the row back. A real customer can never be renamed by it.

declare(strict_types=1);

use App\Models\Organization;
use App\Support\Platform\PlatformAuditLogger;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$base = getcwd();
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $from, $to, $reason] = array_pad($argv, 4, '');
$from = trim($from);
$to = trim($to);
if ($from === '' || $to === '' || trim($reason) === '') {
    fwrite(STDERR, "  ✗ usage: rename-internal-org.php \"<exact current name>\" \"<new name>\" \"<reason>\"\n");
    exit(2);
}

$hits = Organization::query()->withTrashed()->where('name', $from)->get();
if ($hits->count() !== 1) {
    fwrite(STDERR, "  ✗ REFUSED: {$hits->count()} organisations are named [{$from}] — expected exactly one; nothing written\n");
    exit(1);
}
$org = $hits->first();
if (! $org->is_internal) {
    fwrite(STDERR, "  ✗ REFUSED: [{$from}] is not marked internal — this script never renames a customer; nothing written\n");
    exit(1);
}
if (Organization::query()->withTrashed()->where('name', $to)->exists()) {
    fwrite(STDERR, "  ✗ REFUSED: an organisation is already named [{$to}]; nothing written\n");
    exit(1);
}

DB::transaction(function () use ($org, $from, $to, $reason): void {
    $org->forceFill(['name' => $to])->save();
    app(PlatformAuditLogger::class)->record('platform.customer.renamed', ['via' => 'cli', 'from' => $from, 'to' => $to], 'organization', (string) $org->id, reason: $reason);
});

$fresh = DB::table('organizations')->where('id', $org->id)->first(['name', 'is_internal', 'lifecycle_lock']);
printf("  %s…  name: [%s] → [%s] · internal: %s · lock: %s\n", substr((string) $org->id, 0, 8), $from, (string) $fresh->name,
    $fresh->is_internal ? 'yes' : 'NO (!!)', $fresh->lifecycle_lock ?? 'none');
exit($fresh->name === $to && $fresh->is_internal ? 0 : 1);
