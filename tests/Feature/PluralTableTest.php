<?php

use App\Support\I18n\PluralTable;

// 2026-12-08 · D-SCHEDULE-BULK-NITS (c) — a page's script says "N shifts will be saved" for any N up to a bound without asking
// the server. It used to be sent one finished sentence per N (trans_choice() for every N, every render); PluralTable sends
// each DISTINCT form once and, per N, which form — and the script fills in :count. This proves the sentence the script
// builds for N is EXACTLY trans_choice()'s, for every N, in languages whose plural rules differ: English and German
// ({1}…|[0,*]…), Russian and Polish (three forms by the last digits), Arabic (six, with {0}), Hindi ([2,*], so 0 falls to
// the language's own rule), Japanese (one form).

/** The sentence the dialog's script builds for $n (resources/views/livewire/operator/schedule.blade.php, say()). */
function pluralTableSay(array $table, int $n): string
{
    $form = $table['forms'][$table['pick'][$n]] ?? null;

    return $form === null ? '' : (string) preg_replace('/:count|:Count|:COUNT/', (string) $n, $form);
}

it('says every count exactly as trans_choice() does, in languages with different plural rules', function (string $locale) {
    app()->setLocale($locale);

    foreach (['livewire/operator/schedule.preview_save', 'livewire/operator/schedule.preview_clear'] as $key) {
        $table = PluralTable::for($key, 200);

        expect($table['pick'])->toHaveCount(201);
        for ($n = 0; $n <= 200; $n++) {
            expect(pluralTableSay($table, $n))->toBe(trans_choice($key, $n, ['count' => $n]), "{$locale} {$key} n={$n}");
        }
        // each form is sent ONCE, and only the forms some count uses
        expect($table['forms'])->toBe(array_values(array_unique($table['forms'])))
            ->and(array_values(array_unique($table['pick'])))->toHaveCount(count($table['forms']));
    }
})->with(['en', 'de', 'ru', 'pl', 'ar', 'hi', 'ja']);

it('keeps English’s two forms — one for 1, one for every other count', function () {
    app()->setLocale('en');

    $table = PluralTable::for('livewire/operator/schedule.preview_save', 5);

    expect($table)->toBe([
        'forms' => [':count shifts will be saved.', ':count shift will be saved.'],
        'pick' => [0, 1, 0, 0, 0, 0],
    ]);
});

it('falls back as trans_choice() does when the reader’s language has no such key yet', function () {
    // a new key is English until it is translated: trans_choice() then takes the English line AND English's plural rules.
    // ⚠️ The line has NO explicit ranges, so the rules decide: Russian's would say "5 thing" and "21 thing" (its third form
    //    is missing, so the first stands in) — a table built with the reader's rules is wrong from 5 (SCHED-NITS-M5).
    app('translator')->addLines(['pluraltabletest.only_english' => ':count thing|:count things'], 'en');
    app()->setLocale('ru');

    $table = PluralTable::for('pluraltabletest.only_english', 25);

    expect($table['forms'])->toBe([':count things', ':count thing'])
        ->and(pluralTableSay($table, 5))->toBe('5 things')
        ->and(pluralTableSay($table, 21))->toBe('21 things');
    for ($n = 0; $n <= 25; $n++) {
        expect(pluralTableSay($table, $n))->toBe(trans_choice('pluraltabletest.only_english', $n, ['count' => $n]));
    }
});
