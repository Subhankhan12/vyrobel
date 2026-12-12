<?php

declare(strict_types=1);

namespace App\Support\View;

use BackedEnum;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use JsonSerializable;
use stdClass;
use UnitEnum;

/**
 * 2026-12-12 (D-VY28-UNSAFE-EVAL) — `@js()` and `JsLiteral::from()`: a PHP value as a JavaScript LITERAL that Alpine's CSP build can
 * read. Laravel's own `Js::from()` writes an array as `JSON.parse('…')`, and the CSP build refuses every global, JSON included — so
 * every `x-data="{ rows: @js($rows) }"` would stop working the day 'unsafe-eval' leaves the policy.
 *
 * The literal it writes is safe in BOTH places a view puts one — inside a double-quoted HTML attribute and inside a `<script>`:
 *   · strings are single-quoted, and every character that could end the attribute, the string or the script is an escape code
 *     (Js::encode's flags: `"` → ", `'` → ', `<` `>` → < >, `&` → &) — so no raw quote ever appears;
 *   · object keys are single-quoted strings the same way; lists stay lists, objects stay objects (an empty one stays `{}`);
 *   · numbers, true, false and null as they are.
 * A string alone renders exactly as Laravel renders it (`'…'`), so the 600-odd `@js(__('…'))` uses are byte-for-byte unchanged.
 */
final class JsLiteral
{
    public static function from(mixed $data, int $flags = 0, int $depth = 512): HtmlString
    {
        if ($data instanceof Js) {
            return new HtmlString($data->toHtml());
        }
        if ($data instanceof Htmlable && ! $data instanceof Arrayable && ! $data instanceof Jsonable && ! $data instanceof JsonSerializable) {
            $data = $data->toHtml();
        }
        if ($data instanceof UnitEnum) {
            $data = $data instanceof BackedEnum ? $data->value : $data->name;
        }
        if (is_string($data) || is_int($data) || is_float($data) || is_bool($data) || $data === null) {
            return new HtmlString(Js::from($data, $flags, $depth)->toHtml());
        }

        // anything structured: through Laravel's own encoder (Jsonable, Arrayable, JsonSerializable, models …), then rebuilt as a literal
        $decoded = json_decode(Js::encode($data, $flags, $depth), false, $depth);

        return new HtmlString(self::literal($decoded));
    }

    private static function literal(mixed $value): string
    {
        if (is_array($value)) {
            return '['.implode(',', array_map(self::literal(...), $value)).']';
        }
        if ($value instanceof stdClass) {
            $parts = [];
            foreach (get_object_vars($value) as $key => $item) {
                $parts[] = self::string((string) $key).':'.self::literal($item);
            }

            return '{'.implode(',', $parts).'}';
        }
        if (is_string($value)) {
            return self::string($value);
        }

        return (string) json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
    }

    /** A single-quoted JavaScript string with no raw quote, angle bracket or ampersand in it (Js::encode's escape codes). */
    private static function string(string $value): string
    {
        return "'".substr(Js::encode($value), 1, -1)."'";
    }
}
