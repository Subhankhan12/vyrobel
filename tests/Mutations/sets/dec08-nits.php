<?php

declare(strict_types=1);

// 2026-12-08 — three small recorded defects (docs/memory/briefs/RACK-FOLLOWUPS-2026-12-08.md §1):
//   · D-MATCHER-GUARD-CURLY — the matcher guard's walker counts `{$`, `${` and `#[` as openers;
//   · D-SCHEDULE-BULK-NITS — a mid-batch leave clash is worded through the batch's keys, an unchanged shift writes no audit
//     row, the dialog gets each plural form once (PluralTable), and only the current refusal shows;
//   · D-UPLOAD-MESSAGE-WORDING — one rule says every upload size limit (ChatFiles::limitFigure / limitSentence).
// Every entry must turn its aimed test red.
//
// ⚠️ The view and controller entries (UPL-M7 … UPL-M12) are caught by UploadLimitWordingTest's SOURCE scan (and UPL-M7 also
//    by its page render), not by a page served at a small limit: the limit comes from upload_max_filesize / post_max_size,
//    which a running test cannot lower (PHP_INI_PERDIR). The rule itself (UPL-M1 … UPL-M6) is proven on values.
// ⚠️ Not here: the dialog script's say() (resources/views/livewire/operator/schedule.blade.php) — JavaScript, which no
//    PHP test runs. PluralTableTest proves its PHP mirror; the script itself was checked in a browser.

return [
    // ── D-MATCHER-GUARD-CURLY ────────────────────────────────────────────────────────────────────────────────────────
    [
        'id' => 'MATCH-CURLY-M1',
        'name' => 'The walker no longer counts the {$ of an interpolated string as an opener',
        'file' => 'tests/Feature/NegatedVariadicMatcherGuardTest.php',
        'old' => 'in_array($c[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], true)',
        'new' => 'in_array($c[0], [T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], true)',
        'tests' => [['file' => 'tests/Feature/NegatedVariadicMatcherGuardTest.php', 'filter' => 'inside a matcher call as part of it']],
    ],
    [
        'id' => 'MATCH-CURLY-M2',
        'name' => 'The walker no longer counts the ${ of an interpolated string as an opener',
        'file' => 'tests/Feature/NegatedVariadicMatcherGuardTest.php',
        'old' => 'in_array($c[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], true)',
        'new' => 'in_array($c[0], [T_CURLY_OPEN, T_ATTRIBUTE], true)',
        'tests' => [['file' => 'tests/Feature/NegatedVariadicMatcherGuardTest.php', 'filter' => 'inside a matcher call as part of it']],
    ],
    [
        'id' => 'MATCH-CURLY-M3',
        'name' => 'The walker no longer counts an attribute\'s #[ as an opener',
        'file' => 'tests/Feature/NegatedVariadicMatcherGuardTest.php',
        'old' => 'in_array($c[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], true)',
        'new' => 'in_array($c[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)',
        'tests' => [['file' => 'tests/Feature/NegatedVariadicMatcherGuardTest.php', 'filter' => 'inside a matcher call as part of it']],
    ],

    // ── D-SCHEDULE-BULK-NITS ─────────────────────────────────────────────────────────────────────────────────────────
    [
        'id' => 'SCHED-NITS-M1',
        'name' => 'A leave clash found mid-batch escapes as assign()\'s own English refusal, not the batch\'s',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => 'throw new ShiftBatchConflictException([[\'user_id\' => $e->userId, \'name\' => $e->name, \'date\' => $e->date]]);',
        'new' => 'throw $e;',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'words a leave clash found mid-batch']],
    ],
    [
        'id' => 'SCHED-NITS-M2',
        'name' => 'A shift already set that way is written and audited again',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => 'if ((string) $existing->shift_type === $type) {',
        'new' => 'if (false) {',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'writes an audit row for each real change only']],
    ],
    [
        'id' => 'SCHED-NITS-M3',
        'name' => 'The earlier server refusal stays shown beside the dialog\'s own over-limit refusal',
        'file' => 'resources/views/livewire/operator/schedule.blade.php',
        'old' => '<div class="vy-sch-dlg-error" role="alert" x-show="! overLimit()">',
        'new' => '<div class="vy-sch-dlg-error" role="alert">',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'hides the earlier refusal']],
    ],
    [
        'id' => 'SCHED-NITS-M4',
        'name' => 'The dialog is sent a finished sentence for every possible total again',
        'file' => 'resources/views/livewire/operator/schedule.blade.php',
        'old' => 'save: @js($canManage ? \App\Support\I18n\PluralTable::for(\'livewire/operator/schedule.preview_save\', $maxShifts) : [\'forms\' => [], \'pick\' => []]),',
        'new' => 'save: @js($canManage ? collect(range(0, $maxShifts))->map(fn ($n) => trans_choice(\'livewire/operator/schedule.preview_save\', $n, [\'count\' => $n]))->all() : []),',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'sends the dialog each plural form once']],
    ],
    [
        'id' => 'SCHED-NITS-M5',
        'name' => 'PluralTable reads an untranslated key with the reader\'s plural rules, not the fallback\'s as trans_choice() does',
        'file' => 'app/Support/I18n/PluralTable.php',
        'old' => '$locale = $translator->hasForLocale($key) ? $translator->getLocale() : $translator->getFallback();',
        'new' => '$locale = $translator->getLocale();',
        'tests' => [['file' => 'tests/Feature/PluralTableTest.php', 'filter' => 'falls back as trans_choice']],
    ],
    [
        'id' => 'SCHED-NITS-M6',
        'name' => 'PluralTable sends a form per count instead of each distinct form once',
        'file' => 'app/Support/I18n/PluralTable.php',
        'old' => '$index = array_search($form, $forms, true);',
        'new' => '$index = false;',
        'tests' => [['file' => 'tests/Feature/PluralTableTest.php', 'filter' => 'two forms']],
    ],

    // ── D-UPLOAD-MESSAGE-WORDING ─────────────────────────────────────────────────────────────────────────────────────
    [
        'id' => 'UPL-M1',
        'name' => 'Exactly 1 MB is said in KB ("1024 KB")',
        'file' => 'app/Support/Messaging/ChatFiles.php',
        // two lines: humanSize() holds the same `if` — the comment below it is this one's own
        'old' => 'if ($bytes >= 1048576) {'."\n".'            // whole MB, then the tenths',
        'new' => 'if ($bytes > 1048576) {'."\n".'            // whole MB, then the tenths',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'says a limit in MB from 1 MB up']],
    ],
    [
        'id' => 'UPL-M2',
        'name' => 'The tenth is rounded to nearest, so the figure can promise more than the server takes (1.46 MB said as 1.5)',
        'file' => 'app/Support/Messaging/ChatFiles.php',
        'old' => '$tenth = intdiv(($bytes % 1048576) * 10, 1048576);',
        'new' => '$tenth = (int) round(($bytes % 1048576) * 10 / 1048576);',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'says a limit in MB from 1 MB up']],
    ],
    [
        'id' => 'UPL-M3',
        'name' => 'A limit under 1 KB is said as 0 KB',
        'file' => 'app/Support/Messaging/ChatFiles.php',
        'old' => '\'figure\' => (string) max(1, intdiv($bytes, 1024))',
        'new' => '\'figure\' => (string) intdiv($bytes, 1024)',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'never says 0']],
    ],
    [
        'id' => 'UPL-M4',
        'name' => 'The decimal is written with a point in every language',
        'file' => 'app/Support/Messaging/ChatFiles.php',
        'old' => '\'figure\' => LocalNumber::decimal($tenth === 0 ? (string) $whole : $whole.\'.\'.$tenth)',
        'new' => '\'figure\' => ($tenth === 0 ? (string) $whole : $whole.\'.\'.$tenth)',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'writes the decimal in the reader']],
    ],
    [
        'id' => 'UPL-M5',
        'name' => 'A limit below 1 MB is said with the MB sentence ("up to 64 MB")',
        'file' => 'app/Support/Messaging/ChatFiles.php',
        'old' => ': (string) __($kbKey, [\'kb\' => $size[\'figure\']] + $replace);',
        'new' => ': (string) __($mbKey, [$mbName => $size[\'figure\']] + $replace);',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'picks the MB sentence']],
    ],
    [
        'id' => 'UPL-M6',
        'name' => 'A sentence that names its figure :size (team chat\'s) is left with ":size MB"',
        'file' => 'app/Support/Messaging/ChatFiles.php',
        'old' => '? (string) __($mbKey, [$mbName => $size[\'figure\']] + $replace)',
        'new' => '? (string) __($mbKey, [\'mb\' => $size[\'figure\']] + $replace)',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'picks the MB sentence']],
    ],
    [
        'id' => 'UPL-M7',
        'name' => 'Team chat\'s hint prints the raw figure again ("0.0625 MB")',
        'file' => 'resources/views/livewire/operator/team-chat.blade.php',
        'old' => '\'mb\' => e($hintLimit[\'figure\'])])',
        'new' => '\'mb\' => \'<span x-text="limits.mb"></span>\'])',
        'tests' => [
            ['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'leaves no message composer working out a size figure'],
            ['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'gives the team chat page its sentences finished'],
        ],
    ],
    [
        'id' => 'UPL-M8',
        'name' => 'The Inbox composer floors the request budget to whole MB in the browser again ("over 0 MB")',
        'file' => 'resources/views/livewire/operator/operator-inbox.blade.php',
        'old' => 'if (size > cfg.post) { this.error = cfg.over; return; }',
        'new' => 'if (size > cfg.post) { this.error = @js(__(\'livewire/operator/operator-inbox.files_over_limit\', [\'mb\' => \':mb\'])).replace(\':mb\', () => Math.floor(cfg.post / 1048576)); return; }',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'leaves no message composer working out a size figure']],
    ],
    [
        'id' => 'UPL-M9',
        'name' => 'The owner composer floors the request budget to whole MB again ("over 0 MB")',
        'file' => 'resources/views/livewire/owner/messages.blade.php',
        'old' => '\'over\' => \App\Support\Messaging\ChatFiles::limitSentence($uploadLimits[\'post_bytes\'], \'livewire/operator/operator-inbox.files_over_limit\', \'php/support/messaging/chat_files.files_over_kb\'),',
        'new' => '\'over\' => __(\'livewire/operator/operator-inbox.files_over_limit\', [\'mb\' => (int) floor($uploadLimits[\'post_bytes\'] / 1048576)]),',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'leaves no message composer working out a size figure']],
    ],
    [
        'id' => 'UPL-M10',
        'name' => 'The voice recorder prints the raw figure again ("0.0625 MB")',
        'file' => 'resources/views/partials/chat-media.blade.php',
        'old' => 'const error = @js(\App\Support\Messaging\ChatFiles::limitSentence(\App\Support\Messaging\ChatFiles::limits()[\'file_bytes\'], \'php/http/controllers/operator/inbox_action_controller.voice_too_big\', \'php/support/messaging/chat_files.voice_up_to_kb\'));',
        'new' => 'const error = @js(__(\'php/http/controllers/operator/inbox_action_controller.voice_too_big\', [\'mb\' => \':mb\'])).replace(\':mb\', () => String(fileLimitBytes / 1048576));',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'leaves no message composer working out a size figure']],
    ],
    [
        'id' => 'UPL-M11',
        'name' => 'The Inbox reply refusal names the raw figure again',
        'file' => 'app/Http/Controllers/Operator/InboxActionController.php',
        'old' => '\'voice.max\' => ChatFiles::limitSentence($fileBytes, \'php/http/controllers/operator/inbox_action_controller.voice_too_big\', \'php/support/messaging/chat_files.voice_up_to_kb\'),',
        'new' => '\'voice.max\' => __(\'php/http/controllers/operator/inbox_action_controller.voice_too_big\', [\'mb\' => $mb]),',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'leaves no message composer working out a size figure']],
    ],
    [
        'id' => 'UPL-M12',
        'name' => 'Team chat floors the request budget to whole MB in the browser again ("over 0 MB")',
        'file' => 'resources/views/livewire/operator/team-chat.blade.php',
        'old' => 'if (size > this.limits.post) { this.error = T.filesTooBigTogether; return; }',
        'new' => 'if (size > this.limits.post) { this.error = T.filesTooBigTogether.replace(\':mb\', () => String(Math.floor(this.limits.post / 1048576))); return; }',
        'tests' => [['file' => 'tests/Feature/UploadLimitWordingTest.php', 'filter' => 'leaves no message composer working out a size figure']],
    ],
];
