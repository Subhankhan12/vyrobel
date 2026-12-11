<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;

uses(DatabaseTransactions::class);

// ⚠️⚠️ THE WEBSITE'S CLAIMS, SECOND PASS (2026-12-11 — D-SITE-QUOTES, D-SITE-APARTMENTS-TIMELINE, D-SITE-VILLAS,
// D-SITE-CHANNEL-CLAIMS, D-SITE-SMALL, and what per-unit pricing (VY-22) and the Essential team limit (VY-21) made false).
//
// Each sentence was read on the page and checked against the code before it was changed. The facts they now follow:
//   • no booking site can be connected yet — Channex is built and dormant until its key is set, and its messages and
//     reviews are not taken: the inbox holds in-app and logged conversations;
//   • live card payments are off — a storefront booking is made with its balance due at the property (VY-01);
//   • owners are paid by bank transfer that the team records (the manual rail); automatic payouts are dormant;
//   • an expense the team adds waits for the owner (#68); a repair cost from a work order is charged when it is done;
//     there is no approval threshold;
//   • arrival info opens 2 days before arrival by default (`ArrivalPack::LEAD_DAYS`), needs the balance paid by default,
//     and online check-in only if the property asks; its email goes at 09:00; the check-in link goes with the booking;
//   • the cleaning board puts rooms with a guest arriving TODAY first; "Assign all" spreads the work by load;
//   • reports cover this year, the year to date, the last six months or one month — not any range;
//   • prices are per unit (VY-22); the channel manager is Pro-only and Essential holds five team members (VY-21);
//   • only contact@vyrobel.com has a mailbox — sales@ does not exist;
//   • there are no customers: no "most popular", no operators' stories, no named people.
//
// ⚠️ RENDERED, LIKE VY-09: the page the router serves, head included (descriptions and FAQ data are published too).

/** The page as a visitor reads it — entities decoded, typographic apostrophes folded. */
function scdPage(string $key): string
{
    $page = html_entity_decode(mkPage($key), ENT_QUOTES | ENT_HTML5);

    return str_replace(["\u{2019}", '\\\''], "'", $page);
}

/** @return array<string, array{0: string, 1: list<string>, 2: list<string>}> */
dataset('december site claims', [
    'home' => ['home', [
        'Commission that stayed with operators', 'data-livecommission', 'data-heroroi', '€31,000', 'commission kept a year',
        'Drag your own photography', 'every one is in every plan', 'Plans differ by portfolio size', 'any number of units',
        'One property account', 'Illustrative pricing', 'Most popular', 'first direct booking this week',
        'Most operators are taking direct bookings', 'listings in sync', 'every channel', 'off sale everywhere',
        'whichever channel it came from', 'at four this morning', 'arrives first', 'real payments',
        'workload balanced automatically', "operators' stories", 'or arrives from a channel', 'Move the sliders',
    ], [
        'Eighteen modules, and seventeen are in every plan', 'Essential includes up to five team members',
        'Prices are per unit on your rack, before tax', 'Card payments and channel connections are built, and not switched on yet',
        'Read the example scenarios',
    ]],
    'product' => ['product', [
        'including on the channels', 'One thread, whatever the channel', 'from every channel', 'with their approval',
        'confirmation within seconds', 'They pay on your own domain', 'for approval before they land on a statement',
        'retries', 'generate as PDF and CSV automatically', 'the payout on its way', 'book and pay',
    ], [
        'the balance is settled at the property until card payments are switched on',
        'A repair cost from a work order is charged when the work is done',
    ]],
    'features' => ['features', [
        'every channel', 'Keep your OTA listings in sync', 'stops it selling everywhere', 'real card payments',
        'Releases tomorrow, 16:00', 'ID verified', 'retries', 'Maintenance costs and proposed rate changes',
        'e-signature', 'a property manager', 'any custom date range', 'referrals', 'currency and payout day',
        'failed with the reason',
    ], [
        'built, and not connected yet', 'automatic payouts through Stripe are built, and not switched on yet',
        'A repair cost from a work order is charged when the work is done',
    ]],
    'modules' => ['modules', [
        'Nothing is a module you buy', 'The quote you get is the invoice you pay', 'Sync all now',
        'Connect a new channel in a few steps', 'in step with your live availability', 'WIP limits',
        'peak months highlighted', 'Custom date ranges', 'Referral landing page', 'ID verification', 'e-sign',
        'withdrawals', 'On-desk card and cash', 'referral rewards', 'Method, currency',
    ], [
        'Two things differ by plan', 'Built, and not connected yet',
    ]],
    'for apartments' => ['for-apartments', [
        'Every channel in one inbox', 'T−7 days', 'T−1 day, 16:00', 'One reminder if it is not done', 'arriving first',
        'Bram Hoekstra', 'none of them need you', 'house rules, on their own phone',
    ], [
        'Two days before arrival unless you choose another number', 'The link comes in the booking confirmation',
        'you can require online check-in too', 'The fifth is yours',
    ]],
    'for hotels' => ['for-hotels', [
        'Petar Novak', 'covers every channel', 'taking cards', 'arrives first', 'over any range you choose',
        'peak months flagged', 'the second housekeeping marked it',
    ], [
        'Card payments are built, and not switched on yet',
    ]],
    'for villas' => ['for-villas', [
        'Chara Melis', 'over the threshold you set', 'recurring jobs', 'released the morning they arrive',
        'Managers tell us', 'those nights everywhere', 'on every channel',
    ], [
        'only an approved expense reaches the statement', 'A repair cost from a work order is charged when the work is done',
    ]],
    'how it works' => ['how-it-works', [
        'Synced 2 min ago', '>Connected<', 'the same night everywhere', 'link your existing OTA listings',
        'Channel sync keeps the OTAs honest', 'Card payments, deposits and refunds handled', 'Most teams need one shift',
        'Most operators keep them running', 'no double-booking between them', 'and most do', 'In the EU',
        'Petar Novak', 'Ines Santos', 'Andreas Kell', 'First month on Vyrobel', 'export everything',
    ], [
        'Not connected yet', 'illustrative figures', 'On shared hosting provided by Hostinger',
        'a direct booking can take a night a channel already sold',
    ]],
    'switching' => ['switching', [
        'the channels flip', 'channel reconnections queue', 'is synced across', 'Channel cutover',
        'point the channels back', 'Vyrobel receives from it', 'before the channels reconnect', 'an hour of training each',
    ], [
        'or your storefront can sell it again',
    ]],
    'pricing' => ['pricing', [
        'Set your numbers and see', 'guest data in full', 'For most portfolios',
    ], [
        'The calculator is not built yet',
    ]],
    'scenarios' => ['case-studies', ['Repairs over €200', 'arrives first'], []],
    'story · Lisbon' => ['story-lisbon', ['including on the channels', 'across every channel', 'in the same second', 'Channels moved on'], []],
    'story · Cyclades' => ['story-cyclades', ['Channels cut over'], []],
    'story · Rotterdam' => ['story-rotterdam', ['the afternoon before'], []],
    'about' => ['about', ['Export everything, any time'], []],
    'terms' => ['terms', [
        'flat-rate', 'not billed per unit', 'sales@vyrobel.com', 'price-change terms', 'treatment of a failed payment',
    ], [
        'per active unit', 'prorated by Stripe', 'If a payment fails, you have 7 days',
        'A price change applies to new subscriptions only', 'contact@vyrobel.com', 'Last updated 11 December 2026.',
    ]],
    'privacy' => ['privacy', ['sales@vyrobel.com'], ['contact@vyrobel.com']],
]);

it('⚠️⚠️ the page no longer makes the statement — and says the true thing in its place', function (string $key, array $gone, array $present) {
    $page = scdPage($key);

    foreach ($gone as $words) {
        expect($page)->not->toContain($words);
    }
    foreach ($present as $words) {
        expect($page)->toContain($words);
    }
})->with('december site claims');

it('⚠️ names no invented person on ANY marketing page — the audience pages included, which the company-page sweep never read', function () {
    // MarketingCompanyPagesTest sweeps the company pages only; three of these names sat on /for-* in an otherwise empty
    // quote band, and three more in the how-it-works team mock. There are no customers and no staff to name.
    $people = ['Bram Hoekstra', 'Petar Novak', 'Chara Melis', 'Nadia Farouk', 'Ines Santos', 'Andreas Kell'];
    $pages = collect((array) glob(resource_path('views/marketing/*.blade.php')))
        ->map(fn (string $f): string => basename($f, '.blade.php'));

    expect($pages->count())->toBeGreaterThanOrEqual(20);   // the sweep must not quietly shrink

    foreach ($pages as $page) {
        $html = mkPage($page);
        foreach ($people as $person) {
            expect($html)->not->toContain($person);
        }
    }
});

it('keeps the terms\' date when a visitor reads it later (it was today\'s date on every visit)', function () {
    $clock = Carbon::getTestNow();
    try {
        Carbon::setTestNow('2031-05-06 12:00:00');
        expect(mkPage('terms'))->toContain('Last updated 11 December 2026.')->not->toContain('6 May 2031');
    } finally {
        Carbon::setTestNow($clock);
    }
});

// ⚠️ The try-booking page's production state (no demo property) is guarded in MarketingTryBookingTest, where the demo
//    property is seeded — so hiding it there proves the switch, and its biconditional test is the positive control.

it('labels the footer calculator link as coming (the calculator is not built)', function () {
    expect(scdPage('home'))->toContain('Commission calculator · coming');
});
