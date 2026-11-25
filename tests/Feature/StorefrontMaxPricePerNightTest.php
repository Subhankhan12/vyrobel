<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;

// ⚠️ D-STOREFRONT-MAXPRICE-TOTAL (seen live 2026-11-25; fixed the same day) — "MAX PRICE" IS THE PRICE PER NIGHT.
//
// Each storefront card leads with the nightly price ("€250.00 / night") and the slider said only "Max price €300" — but it compared the
// STAY's grand total, so over two nights a €250-a-night room vanished under a €300 cap (measured live: 0 stays at €300, 2 at €600). The
// cap, the slider's ceiling and its label now all speak the card's first figure: the price per night.

uses(DatabaseTransactions::class);

it('⚠️ keeps a room whose NIGHTLY price is under the cap even when its stay total is over it', function () {
    $s = publicPropertyScenario(1, 12000);   // €120 a night
    $twoNights = 'check_in=2026-09-02&check_out=2026-09-04&adults=2';   // €240 for the stay

    // €150 a night: the €120-a-night room stays (the old total-based filter hid it: €240 > €150)
    $this->get("/book/{$s['property']->slug}?{$twoNights}&max_price=150")->assertOk()
        ->assertSee('€120.00', false)->assertDontSee('No rooms fit these dates', false);

    // €100 a night: under the room's €120 — it is filtered out
    $this->get("/book/{$s['property']->slug}?{$twoNights}&max_price=100")->assertOk()
        ->assertSee('No rooms fit these dates', false);
});

it('the slider\'s ceiling is the dearest NIGHTLY price, and its label says per night', function () {
    $s = publicPropertyScenario(1, 12000);

    $page = $this->get("/book/{$s['property']->slug}?check_in=2026-09-02&check_out=2026-09-05&adults=2&max_price=110")->assertOk();

    // three nights at €120 = €360 total — the ceiling is 120 (a night), not 360
    $page->assertSee('name="max_price" min="0" max="120"', false);
    $page->assertSee('data-per-night="'.__('booking/browse.per_night').'"', false);
    $page->assertSee('€110 '.__('booking/browse.per_night'), false);
});
