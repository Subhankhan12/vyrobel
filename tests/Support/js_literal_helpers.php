<?php

declare(strict_types=1);
use PHPUnit\Framework\Assert;

/*
 * 2026-12-12 (D-VY28-UNSAFE-EVAL) — reading back a value a page wrote with `@js()` / `JsLiteral::from()`.
 *
 * Before the policy dropped 'unsafe-eval', `@js($array)` wrote `JSON.parse('…')` and the tests decoded the JSON inside it. Alpine's
 * CSP build refuses that global, so a page now writes a plain JavaScript LITERAL: single-quoted strings whose every quote, angle
 * bracket and ampersand is an escape code (' " < > &). With no raw " anywhere and no raw ' inside a string,
 * swapping the quote marks gives exactly the JSON Laravel's encoder wrote — so the value is decoded from the page itself, never
 * re-typed by hand.
 */

if (! function_exists('jsLiteralAfter')) {
    /**
     * The value written right after $marker (e.g. "roles: " or "vyOwnerAddUnit("), decoded as PHP arrays; null when the marker is not
     * on the page. Reads one literal: an object or a list (bracket-matched, strings skipped), or a lone string, number or keyword.
     */
    function jsLiteralAfter(string $html, string $marker): mixed
    {
        $at = strpos($html, $marker);
        if ($at === false) {
            return null;
        }
        $i = $at + strlen($marker);
        $n = strlen($html);
        while ($i < $n && ctype_space($html[$i])) {
            $i++;
        }
        $start = $i;
        $depth = 0;
        $inString = false;
        for (; $i < $n; $i++) {
            $c = $html[$i];
            if ($inString) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === "'") {
                    $inString = false;
                }

                continue;
            }
            if ($c === "'") {
                $inString = true;
            } elseif ($c === '{' || $c === '[') {
                $depth++;
            } elseif ($c === '}' || $c === ']') {
                if ($depth === 0) {
                    break;              // the end of the object this value sits in, not part of the value
                }
                $depth--;
                if ($depth === 0) {
                    $i++;
                    break;
                }
            } elseif ($depth === 0 && ($c === ',' || $c === ')' || $c === '"' || ctype_space($c))) {
                break;
            }
        }

        return json_decode(str_replace("'", '"', substr($html, $start, $i - $start)), true, 512, JSON_THROW_ON_ERROR);
    }
}

if (! function_exists('alpineBootValue')) {
    /**
     * The value a lifted page component (components/vy-alpine.blade.php) starts $prop with, read off the rendered page.
     *
     * The component's code lives in the shared script and its PHP values arrive in its attribute — `x-data="vyRackNew(@js([...]))"`,
     * read there as `b.<key>`. This reads BOTH halves, so a test proves the wiring as well as the value: the script must still say
     * `prop: b.<key>`, and the page must still send `<key>` in that component's boot values.
     */
    function alpineBootValue(string $html, string $component, string $prop): mixed
    {
        $src = (string) file_get_contents(resource_path('views/components/vy-alpine.blade.php'));
        $at = strpos($src, "Alpine.data('{$component}'");
        Assert::assertNotFalse($at, "vy-alpine registers no component {$component}");
        $next = strpos($src, "Alpine.data('", (int) $at + 1);
        $body = $next === false ? substr($src, (int) $at) : substr($src, (int) $at, $next - (int) $at);
        Assert::assertSame(1, preg_match('/(?<![\w.])'.preg_quote($prop, '/').':\s*b\.(\w+)\b/', $body, $m),
            "{$component} does not start {$prop} from its boot values");

        $boot = jsLiteralAfter($html, $component.'(');
        Assert::assertIsArray($boot, "the page does not mount {$component}");
        Assert::assertArrayHasKey($m[1], $boot, "{$component}'s boot values carry no {$m[1]} (its {$prop})");

        return $boot[$m[1]];
    }
}
