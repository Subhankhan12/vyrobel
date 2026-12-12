<?php

declare(strict_types=1);

use App\Mail\OwnerInviteMail;
use App\Services\OwnerInviteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

/*
 * 2026-12-12 — his report on the owner invitation email: "a more professional, visually appealing, and responsive layout …
 * Fix the 'Set your password' button … Remove all internal testing references … Audit all outgoing email templates … render
 * correctly across desktop and mobile devices in both light and dark modes."
 *
 * What a test CAN hold (a real inbox in dark mode is seen in a browser, not here):
 *   · every email document is FLUID — `width:100%` capped by `max-width`, never a fixed `width:600px` that a phone cannot shrink;
 *   · every email document carries the ONE dark-mode block, and that block maps EVERY colour the templates paint — a colour added
 *     later without a dark counterpart fails here, by name — at AA on its dark plate;
 *   · no template and no English email sentence carries an internal testing label or placeholder;
 *   · the invitation's button has real side padding, a width and centred text — never the old full-width bar with `padding:16px 0`.
 */

const ERS_PARTIAL = 'views/emails/partials/color-scheme.blade.php';

/** The email templates as a reader receives them: Blade comments removed (they never render). */
function ersTemplates(): array
{
    $out = [];
    foreach (glob(resource_path('views/emails/*.blade.php')) ?: [] as $path) {
        $out[basename($path, '.blade.php')] = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($path));
    }

    return $out;
}

function ersRatio(string $a, string $b): float
{
    $lum = static function (string $hex): float {
        $hex = ltrim($hex, '#');
        $c = array_map(static fn (string $p): float => hexdec($p) / 255, str_split($hex, 2));
        $c = array_map(static fn (float $v): float => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    [$x, $y] = [$lum($a), $lum($b)];

    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

it('lays every email document out fluid — a phone shrinks it — and gives each the shared dark-mode block', function () {
    $documents = 0;
    foreach (ersTemplates() as $name => $src) {
        // no container may be FIXED at a pixel width: `width:600px; max-width:600px` cannot shrink below 600 on a 375 px phone
        expect(preg_match('/(?<![-\w])width:\s*\d+px;\s*max-width:\s*\d+px/', $src))->toBe(0, "{$name} has a fixed-width container");
        if (str_contains($src, '</head>')) {
            $documents++;
            expect($src)->toContain("@include('emails.partials.color-scheme')")
                ->not->toContain('content="light"');   // the old light-only declaration — Apple Mail then never used the dark block
        }
    }
    expect($documents)->toBeGreaterThanOrEqual(5);   // layout, owner-invite, password-reset, login-approval, owner-report (marketing-contact is a fragment)

    $partial = (string) file_get_contents(resource_path(ERS_PARTIAL));
    expect($partial)->toContain('<meta name="color-scheme" content="light dark">')
        ->toContain('@media (prefers-color-scheme: dark)')
        ->not->toContain('var(--');
});

it('⚠️⚠️ maps every colour the email templates paint to a dark counterpart — at AA on its dark plate', function () {
    $partial = (string) file_get_contents(resource_path(ERS_PARTIAL));
    $dark = substr($partial, (int) strpos($partial, '@media (prefers-color-scheme: dark)'));
    $dark = substr($dark, 0, (int) strpos($dark, '@media (max-width'));

    // every TEXT colour and every SURFACE the templates paint (white text, the button and the band's own plates stay as they are)
    $keep = ['#FFFFFF', '#C2410C', '#B03808', '#D9662E', '#2B2320', '#F6EBE2'];
    $text = $surface = [];
    foreach (ersTemplates() as $src) {
        preg_match_all('/(?<![-\w])color:\s*(#[0-9A-Fa-f]{6})/', $src, $t);
        preg_match_all('/background(?:-color)?:\s*(#[0-9A-Fa-f]{6})|bgcolor="(#[0-9A-Fa-f]{6})"/', $src, $b);
        $text = array_merge($text, $t[1]);
        $surface = array_merge($surface, array_filter(array_merge($b[1], $b[2])));
    }
    $text = array_values(array_unique(array_map('strtoupper', $text)));
    $surface = array_values(array_unique(array_map('strtoupper', $surface)));
    expect(count($text))->toBeGreaterThan(5)->and(count($surface))->toBeGreaterThan(5);   // the scan sees the palette

    // each text colour is re-coloured in dark mode (the white of a button and the preheader's wash stay)
    foreach (array_diff($text, ['#FFFFFF', '#F6EBE2']) as $hex) {
        expect($dark)->toContain(' color:'.$hex.'"')->toContain(';color:'.$hex.'"')->toContain('[style^="color:'.$hex.'"]');   // all three ways a style writes it
    }
    // each light surface is re-plated (the button, the band and the dark plate keep their own colour)
    foreach (array_diff($surface, $keep) as $hex) {
        expect($dark)->toContain(':'.$hex.'"');
    }

    // and every dark pair the block writes reads at AA: each ink on each dark plate
    preg_match_all('/\{\s*color:\s*(#[0-9A-F]{6})\s*!important/', $dark, $inks);
    preg_match_all('/background-color:\s*(#[0-9A-F]{6})\s*!important/', $dark, $plates);
    expect($inks[1])->not->toBeEmpty()->and($plates[1])->not->toBeEmpty();
    foreach ($inks[1] as $ink) {
        foreach ($plates[1] as $plate) {
            expect(ersRatio($ink, $plate))->toBeGreaterThanOrEqual(4.5, "{$ink} on {$plate}");
        }
    }
});

it('⚠️ carries no internal testing label or placeholder in any email template or English email sentence', function () {
    $banned = '/TEST TENANT|not a customer|\bPROBE\b|lorem ipsum|\bplaceholder\b|\bTODO\b|\bFIXME\b|\bdummy\b/i';

    foreach (ersTemplates() as $name => $src) {
        expect(preg_match($banned, $src))->toBe(0, "emails/{$name}");
    }
    foreach (array_merge(glob(lang_path('en/emails/*.php')) ?: [], glob(lang_path('en/php/mail/*.php')) ?: []) as $file) {
        $flat = json_encode(require $file, JSON_UNESCAPED_UNICODE);
        expect(preg_match($banned, (string) $flat))->toBe(0, basename($file));
    }
});

it('⚠️ gives the invitation a real button — side padding, a width, centred words — and names the organisation as it is', function () {
    Mail::fake();
    $s = seedScenario(1);
    $s['org']->forceFill(['name' => 'Harbour & Co'])->save();
    $r = app(OwnerInviteService::class)->invite('Priya Anand', 'button@example.test', [], null, 'owner');
    $mail = new OwnerInviteMail($r['invite'], $r['token'], 'Priya Anand');
    $html = $mail->render();

    preg_match('~<a href="'.preg_quote(url('/invite/'.$r['token']), '~').'" target="_blank" style="([^"]+)">([^<]+)</a>~', $html, $cta);
    expect($cta)->not->toBeEmpty()
        ->and($cta[2])->toBe('Set your password')
        ->and($cta[1])->toContain('display:inline-block')
        ->toContain('padding:15px 40px')
        ->toContain('min-width:200px')
        ->toContain('text-align:center')
        ->toContain('line-height:20px')
        ->not->toContain('padding:16px 0');
    // Outlook ignores an inline-block link's padding — its cell carries the same padding for it
    expect($html)->toContain('mso-padding-alt:15px 40px')
        // fluid on a phone, and the shared dark-mode block in its head
        ->toContain('style="width:100%; max-width:600px;')
        ->toContain('@media (prefers-color-scheme: dark)');

    // the organisation's own name, as stored — escaped — in the subject, the headline and the footer
    expect($mail->envelope()->subject)->toContain('Harbour & Co')
        ->and($html)->toContain('Harbour &amp; Co');
});
