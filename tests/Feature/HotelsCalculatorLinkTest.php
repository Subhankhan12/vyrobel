<?php

declare(strict_types=1);

use App\Support\Marketing\MarketingUrls;

// ⚠️ 2026-12-07 — HIS WORD: on /for-hotels, "Open the calculator" led to "the calculator is coming" (D-SITE-SMALL, one line of it).
//    The commission calculator is not built (resources/views/components/marketing/roi-placeholder.blade.php says so, honestly),
//    so the hotels card may not send a visitor to it as if it were. Read at the RENDERED layer (mkPage), visible text and links.

it('⚠️ the hotels card no longer promises a calculator that is not built', function () {
    $page = html_entity_decode(mkPage('for-hotels'), ENT_QUOTES | ENT_HTML5);

    expect($page)->not->toContain('Open the calculator')
        ->not->toContain('Work out what your current commission bill would look like');
});

it('⚠️ the hotels card offers the true action: the demo request on the contact page', function () {
    $html = mkPage('for-hotels');

    // the card's button, found by its words, and where it goes
    expect(preg_match('~<a\b[^>]*\bhref="([^"]+)"[^>]*>\s*Ask us for your number\s*</a>~', $html, $cta))->toBe(1);
    expect($cta[1])->toBe(MarketingUrls::path('contact').'#demo');

    // that anchor exists on the contact page (a link to a missing fragment would land at the top, looking fine)
    expect(mkPage('contact'))->toContain('id="demo"');
});

it('CONTROL: the home page still says plainly that the calculator is not built yet', function () {
    expect(mkPage('home'))->toContain('The commission calculator is coming');
});
