<?php

use App\Models\Channel;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/** Put an org on a plan/state (mirrors the BillingAccessGateTest helper). */
function chanBillOrg(string $orgId, string $planCode, string $status): void
{
    app(BillingService::class)->ensurePlans();
    $plan = Plan::query()->where('code', $planCode)->firstOrFail();
    Subscription::create(['organization_id' => $orgId, 'plan_id' => $plan->id, 'status' => $status]);
}

// Operator CHANNELS — the OTA channel manager. Release 2 · C made the Channex connection REAL (Release2ChannexTest covers it);
// these lock what must stay true whatever the connection: the route is Pro-only (Essential → feature-locked); the Direct channel
// and the booking mix are REAL; NO fabricated sync / import / mapping / OTA booking is ever rendered (#39, #37).
// `chanBillOrg()` mirrors the BillingAccessGateTest helper.

// ── 1. Pro org: REAL data, and a connected property with NO mapping is never called "mapped" ─────────
it('renders the channels page with a real Direct channel and never a fabricated sync or mapping', function () {
    Carbon::setTestNow('2026-09-15');
    $s = seedScenario(1);
    chanBillOrg((string) $s['org']->id, 'pro_monthly', 'active');   // Pro grants the channels feature
    book($s, ['unit_id' => $s['units'][0]->id]);                // a real DIRECT booking (source=direct), Sep

    // A connected channel row with NOTHING mapped and nothing ever sent.
    Channel::create([
        'organization_id' => $s['org']->id, 'property_id' => $s['property']->id,
        'provider' => 'channex', 'name' => 'Channex', 'external_property_id' => 'x',
        'status' => 'connected',
    ]);

    $this->actingAs(operatorUser($s, [], 'Property Owner'))->get('/app/channels')
        ->assertOk()
        ->assertSee('Channels')
        ->assertSee('Direct')                                  // the REAL Direct channel
        ->assertSee('Booking.com')->assertSee('Airbnb')->assertSee('Expedia')->assertSee('Vrbo')
        ->assertSee('Booking mix')                             // real by-source mix
        ->assertSee('No room type mapped')                     // 🔒 #37 — the real count, which is none
        ->assertSee('Everything not sent yet')                 // 🔒 #39 — never "last sync 3 min ago"
        // 🔒 #39 — never a fabricated sync/import/last-sync:
        ->assertDontSee('bookings imported')
        ->assertDontSee('last sync 3 min ago')
        ->assertDontSee('3 bookings waiting to import')
        // 🔒 #37 — and never a fabricated MAPPING. ⚠️ Scoped to the CLAIM, not the bare word: a plain assertDontSee('mapped') also
        // matched a CSS comment in the operator layout's <style> block (CSS comments render, Blade comments do not).
        ->assertDontSee('listings mapped')
        ->assertDontSee('1 room type mapped');
    Carbon::setTestNow();
});

// ── 2. 🔒 FEATURE GATE — an Essential org cannot reach /app/channels (channels is Pro-only) ────────
it('gates /app/channels to Pro — an Essential org gets the feature-locked page', function () {
    $s = seedScenario(1);
    chanBillOrg((string) $s['org']->id, 'essential_monthly', 'active');   // Essential excludes channels

    expect($s['org']->fresh()->planAllows('channels'))->toBeFalse();

    $this->actingAs(operatorUser($s, [], 'Property Owner'))->get('/app/channels')
        ->assertStatus(403);   // EnsurePlanFeature → the honest "not in your plan" page
});

// ── 3. The booking mix is REAL (Direct count from real reservations), never fabricated OTA ─────────
it('shows the real booking mix by source — direct is real, OTA is honest', function () {
    Carbon::setTestNow('2026-09-15');
    $s = seedScenario(2);
    chanBillOrg((string) $s['org']->id, 'pro_monthly', 'active');
    book($s, ['unit_id' => $s['units'][0]->id]);
    book($s, ['unit_id' => $s['units'][1]->id]);   // 2 real direct bookings

    $this->actingAs(operatorUser($s, [], 'Property Owner'))->get('/app/channels')
        ->assertOk()
        ->assertSee('Direct')
        ->assertSee('2 direct this month');   // the REAL direct count (never a fabricated OTA figure)
    Carbon::setTestNow();
});
