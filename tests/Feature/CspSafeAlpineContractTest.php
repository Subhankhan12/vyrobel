<?php

declare(strict_types=1);

use App\Models\Property;
use App\Support\View\JsLiteral;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * 2026-12-12 (D-VY28-UNSAFE-EVAL) — the Content-Security-Policy carries no 'unsafe-eval': Livewire runs Alpine's CSP build
 * (config/livewire.php `csp_safe`), which reads every x-… / wire:… expression with its own parser and refuses what that parser does
 * not know. The FULL measure is `node ops/csp-expressions.cjs` (Livewire's own parser over every view — 0 failing when this shipped);
 * this test is the cheap guard the suite runs every time, so the patterns that broke 206 attributes cannot creep back unseen:
 *   · inside an Alpine-evaluated attribute: an arrow function, `?.`, `;` between steps, `if (`, a browser global (Math., window., JSON.,
 *     setTimeout, navigator.), `.replace(':…', () => …)`, or Laravel's own `Js::from(` (it writes `JSON.parse(…)` for an array);
 *   · every `x-data="name(…)"` names a component registered with Alpine.data;
 *   · `@js()` writes a literal the CSP parser reads (JsLiteral), never `JSON.parse`.
 */
function cspViews(): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
    foreach ($it as $f) {
        if (str_ends_with((string) $f, '.blade.php')) {
            $out[str_replace(resource_path('views').'/', '', (string) $f)] = (string) file_get_contents((string) $f);
        }
    }

    return $out;
}

/** Every Alpine-evaluated attribute value in a view (comments, <script> and <style> blanked first — a guard never reads its own prose). */
function cspAttributes(string $src): array
{
    $src = (string) preg_replace_callback('/\{\{--.*?--\}\}|<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>/is', fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $src);
    // a `:prop="…"` on a Blade COMPONENT tag (<x-…>, <livewire:…>) is PHP handed to the component, never Alpine — blanked
    $src = (string) preg_replace_callback('/<(?:x-[\w.:-]+|livewire:[\w.-]+)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s',
        fn ($m) => (string) preg_replace_callback('/\s:[\w.-]+="[^"]*"/', fn ($p) => str_repeat(' ', strlen($p[0]) - substr_count($p[0], "\n")).str_repeat("\n", substr_count($p[0], "\n")), $m[0]), $src);
    preg_match_all('/\s(x-data|x-init|x-show|x-if|x-text|x-html|x-effect|x-for|x-bind:[\w.:-]+|x-on:[\w.:-]+|@[a-z][\w.:-]*|:[a-z][\w.-]*|wire:(?:click|submit|keydown|change|input|blur|init)(?:\.[\w.:-]+)?)="([^"]*)"/', $src, $m, PREG_OFFSET_CAPTURE);
    $out = [];
    foreach ($m[1] as $k => [$name, $at]) {
        $out[] = ['attr' => $name, 'value' => $m[2][$k][0], 'line' => substr_count(substr($src, 0, $at), "\n") + 1];
    }

    return $out;
}

it('⚠️⚠️ no Alpine attribute in any view uses what the CSP build refuses (the measure is ops/csp-expressions.cjs; this is the guard)', function () {
    $forbidden = [
        'an arrow function' => '/=>/',
        'optional chaining' => '/[\w\])]\?\.[A-Za-z_$]/',
        'a null-coalesce' => '/\?\?/',
        'an if statement' => '/(^|[;{\s])if\s*\(/',
        'a browser global' => '/(?<![\w$.])(Math|window|JSON|setTimeout|setInterval|navigator|localStorage|document)\./',
        'Laravel\'s Js::from (JSON.parse for an array)' => '/Illuminate\\\\Support\\\\Js::from\(/',
        'a replace() with a function' => '/\.replace\([^)]*,\s*(\(\)|function)/',
    ];
    $hits = [];
    foreach (cspViews() as $view => $src) {
        foreach (cspAttributes($src) as $a) {
            // Blade inside the value is PHP, never Alpine: judge what is left once {{ }} and @js(…) are taken out
            $v = (string) preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}/s', '0', $a['value']);
            $v = (string) preg_replace('/@js\((?:[^()]|\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))*\)/s', "'x'", $v);
            foreach ($forbidden as $what => $re) {
                if (preg_match($re, $v) === 1) {
                    $hits[] = "{$view}:{$a['line']} {$a['attr']} — {$what}: ".mb_substr($a['value'], 0, 90);
                }
            }
        }
    }
    expect($hits)->toBe([], "these attributes would stop working under Alpine's CSP build:\n".implode("\n", $hits));
});

it('⚠️ no view uses x-html or puts an Alpine expression on an <iframe> — the CSP build refuses both outright (the crawl found them)', function () {
    $hits = [];
    foreach (cspViews() as $view => $src) {
        $src = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $src);
        if (preg_match('/\sx-html=/', $src) === 1) {
            $hits[] = "{$view}: x-html";
        }
        if (preg_match('/<iframe\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*\s(?:x-[\w:.-]+|:[\w.-]+|@[\w.:-]+)=/s', $src) === 1) {
            $hits[] = "{$view}: an Alpine attribute on an <iframe>";
        }
    }
    expect($hits)->toBe([]);
});

it('⚠️ no TRANSLATED sentence carries an Alpine attribute the CSP build refuses (two did — the view scan cannot see them)', function () {
    $hits = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(lang_path('en')));
    foreach ($it as $f) {
        if (! str_ends_with((string) $f, '.php')) {
            continue;
        }
        $walk = function (array $a, string $p) use (&$walk, &$hits, $f): void {
            foreach ($a as $k => $v) {
                if (is_array($v)) {
                    $walk($v, $p.$k.'.');

                    continue;
                }
                if (! is_string($v) || preg_match_all('/\s(x-[\w:.-]+|@[a-z][\w.:-]*|:[a-z][\w.-]*)="([^"]*)"/', $v, $m, PREG_SET_ORDER) === 0) {
                    continue;
                }
                foreach ($m as [, $attr, $expr]) {
                    if (preg_match('/=>|\?\.|\?\?|;|(?<![\w$.])(Math|window|JSON|Number|String|document|navigator)\b/', $expr) === 1 || $attr === 'x-html') {
                        $hits[] = basename((string) $f).' → '.$p.$k.": {$attr}=\"{$expr}\"";
                    }
                }
            }
        };
        $walk((array) include (string) $f, '');
    }
    expect($hits)->toBe([]);
});

it('⚠️ every x-data component a view names is registered with Alpine.data (the CSP build cannot reach a plain global function)', function () {
    $all = implode("\n", cspViews());
    preg_match_all('/x-data="([A-Za-z_$][\w$]*)\s*(\(|")/', $all, $m);
    $missing = [];
    foreach (array_unique($m[1]) as $name) {
        if (preg_match("/Alpine\\.data\\(\\s*['\"]".preg_quote($name, '/')."['\"]/", $all) !== 1) {
            $missing[] = $name;
        }
    }

    expect($missing)->toBe([])
        ->and(config('livewire.csp_safe'))->toBeTrue();
});

it('@js() writes a literal the CSP parser reads — a string as Laravel writes it, an array with no raw quote and no JSON.parse', function () {
    $html = Blade::render('<div x-data="{ rows: @js($rows), label: @js($label) }"></div>', [
        'rows' => ['name' => 'Ana "A"', 'note' => "it's <b> & </script>", 'n' => 2, 'list' => ['a', 'b'], 'none' => new stdClass, 'empty' => []],
        'label' => 'Save',
    ]);

    expect($html)->not->toContain('JSON.parse')
        ->toContain("label: 'Save'")
        ->toContain("{'name':'Ana \\u0022A\\u0022','note':'it\\u0027s \\u003Cb\\u003E \\u0026 \\u003C\\/script\\u003E','n':2,'list':['a','b'],'none':{},'empty':[]}");
    // nothing in the value can end the attribute, the string or a script
    preg_match('/rows: (.*?), label:/', $html, $value);
    expect($value[1])->not->toMatch('/["<>&]/');

    expect((string) JsLiteral::from('plain'))->toBe("'plain'")
        ->and((string) JsLiteral::from(7))->toBe('7')
        ->and((string) JsLiteral::from(null))->toBe('null')
        ->and((string) JsLiteral::from(true))->toBe('true')
        ->and((string) JsLiteral::from([]))->toBe('[]');
});

it('the policy keeps no unsafe-eval, and the shared helpers are on every page where Alpine runs — and on no page without it', function () {
    $alpine = (string) file_get_contents(resource_path('views/components/vy-alpine.blade.php'));
    foreach (['fill', 'round', 'min', 'max', 'str', 'num', 'all', 'setValue', 'indeterminate', 'withQuery', 'queryString', 'hideLater', 'copyFlash', 'readout', 'anyIncludes', 'merge', 'appendValue', 'focusLater', 'enc', 'go', 'confirm'] as $magic) {
        expect($alpine)->toContain("A.magic('{$magic}'");
    }
    expect((string) file_get_contents(resource_path('views/components/vy-selects.blade.php')))->toContain("@if (\$alpine)\n<x-vy-alpine />\n@endif")
        ->and((string) file_get_contents(app_path('Http/Middleware/SecurityHeaders.php')))->not->toMatch("/nonce-\".Vite::cspNonce\\(\\).\"' 'unsafe-eval'/");

    // rendered: the back office carries the helpers; the public pages (which load no Alpine) carry none of them
    $s = seedScenario(1);
    $desk = $this->actingAs(operatorUser($s, [], 'Hotel Manager'))->get(route('app.front-desk'))->assertOk()->getContent();
    expect($desk)->toContain("A.magic('fill'")->toContain("Alpine.data('vyFrontDesk'");
    auth()->logout();
    Property::withoutGlobalScopes()->whereKey($s['property']->id)->update(['slug' => 'csp-'.Str::lower((string) Str::ulid())]);   // the storefront links by it
    $public = $this->get('/stay/'.$s['org']->slug)->assertOk()->getContent();
    expect($public)->not->toContain("A.magic('fill'")->not->toContain('alpine:init');
});
