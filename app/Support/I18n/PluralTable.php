<?php

declare(strict_types=1);

namespace App\Support\I18n;

use Illuminate\Translation\Translator;

/**
 * A plural sentence for EVERY count from 0 to a bound, for a page's script to say without asking the server — the Add shift
 * dialog's live "N shifts will be saved" (2026-12-08, D-SCHEDULE-BULK-NITS). The dialog used to be sent one finished sentence
 * per count: a full trans_choice() for each of 0…200, twice, on every render, and all 402 sentences in the page.
 *
 * This sends each DISTINCT form once (":count" left in, e.g. ":count shifts will be saved.") and, per count, the index of
 * its form — 2 to 6 sentences and a list of small numbers. Each count's form is picked by the translator's OWN selector,
 * from ONE read of the line, in the language trans_choice() would use (the reader's, or the fallback's for a key not
 * translated yet), so every language's plural rules and explicit ranges ({1}, [2,*]) hold as before.
 *
 * ⚠️ The script says count n as `forms[pick[n]]` with :count, :Count and :COUNT replaced by n — exactly what trans_choice()
 *    prints for a line whose only placeholder is :count (PluralTableTest proves it, every count, in seven languages).
 */
final class PluralTable
{
    /**
     * @return array{forms: list<string>, pick: list<int>}
     */
    public static function for(string $key, int $max): array
    {
        $translator = app(Translator::class);
        // trans_choice()'s own choice of language (Translator::localeForChoice): the reader's when it has the key, else the
        // fallback's — for the line AND for the plural rules.
        $locale = $translator->hasForLocale($key) ? $translator->getLocale() : $translator->getFallback();
        $line = $translator->get($key, [], $locale);
        $line = is_string($line) ? $line : $key;
        $selector = $translator->getSelector();

        $forms = [];
        $pick = [];
        for ($n = 0; $n <= $max; $n++) {
            $form = $selector->choose($line, $n, $locale);
            $index = array_search($form, $forms, true);
            if ($index === false) {
                $forms[] = $form;
                $index = count($forms) - 1;
            }
            $pick[] = (int) $index;
        }

        return ['forms' => $forms, 'pick' => $pick];
    }
}
