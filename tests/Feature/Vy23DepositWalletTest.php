<?php

declare(strict_types=1);

use App\Models\Guest;
use App\Models\GuestCreditEntry;
use App\Models\PropertyPolicy;
use App\Services\GuestWalletService;
use App\Support\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;

// ⚠️ D-VY23-DEPOSIT-WALLET (found 2026-11-25 building VY-23; fixed the same day) — THE DEPOSIT SHOWN IS THE DEPOSIT CHARGED, WITH OR
// WITHOUT THE WALLET CREDIT.
//
// The checkout showed one deposit figure — worked out on the total LESS the signed-in guest's wallet credit, which is applied by default.
// Unticking the credit swapped the TOTAL but not the deposit, so the guest read a smaller deposit than the one charged. The page now carries
// both figures, computed by the server, and the same tick swaps them.

uses(DatabaseTransactions::class);

it('⚠️ a deposit checkout with wallet credit carries BOTH deposit figures — the credited one shown, the full one ready', function () {
    test()->travelTo('2026-09-01 10:00:00');
    $s = publicPropertyScenario(units: 1, nightlyMinor: 12000);   // 2 nights → €240
    config(['services.payments.gateway' => 'stripe']);
    onboardOrgForCards($s);
    PropertyPolicy::query()->create(['property_id' => $s['property']->id, 'deposit' => ['required' => true, 'percent' => 30]]);

    $guest = Guest::create(['first_name' => 'Wallet', 'last_name' => 'Guest', 'email' => 'wallet-'.uniqid().'@example.test']);
    app(GuestWalletService::class)->credit($guest, GuestCreditEntry::TYPE_PROMO, 'Loyalty', Money::of(5000, 'EUR'));   // €50

    $page = $this->actingAs($guest, 'guest')
        ->get("/book/{$s['property']->slug}/checkout?room_type_id={$s['roomType']->id}&check_in=2026-09-02&check_out=2026-09-04&adults=2")
        ->assertOk();

    // with the credit: 30% of €190 = €57.00 (rounded up, never more than owed); without it: 30% of €240 = €72.00
    $net = __('booking/checkout.deposit_now_detail', ['amount' => '€57.00', 'percent' => 30]);
    $full = __('booking/checkout.deposit_now_detail', ['amount' => '€72.00', 'percent' => 30]);
    $page->assertSee('<span data-deposit-net>'.e($net).'</span>', false);
    $page->assertSee('<span data-deposit-full hidden>'.e($full).'</span>', false);
    // and the tick swaps them, in the same script that swaps the total
    $page->assertSee("var dNet = document.querySelector('[data-deposit-net]'), dFull = document.querySelector('[data-deposit-full]');", false);
});

it('with no wallet credit there is one deposit figure, exactly as before', function () {
    test()->travelTo('2026-09-01 10:00:00');
    $s = publicPropertyScenario(units: 1, nightlyMinor: 12000);
    config(['services.payments.gateway' => 'stripe']);
    onboardOrgForCards($s);
    PropertyPolicy::query()->create(['property_id' => $s['property']->id, 'deposit' => ['required' => true, 'percent' => 30]]);

    $page = $this->get("/book/{$s['property']->slug}/checkout?room_type_id={$s['roomType']->id}&check_in=2026-09-02&check_out=2026-09-04&adults=2")->assertOk();

    $page->assertSee(e(__('booking/checkout.deposit_now_detail', ['amount' => '€72.00', 'percent' => 30])), false);
    $page->assertDontSee('data-deposit-full', false);
});
