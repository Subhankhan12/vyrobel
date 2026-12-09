<?php

declare(strict_types=1);

// 2026-12-10 — his "fix the message bubble sizing and text wrapping … incoming left, outgoing right" (Messages › Team).
// The run wrapper wore `vy-tc-item`, a name the operator layout styles for the guest Inbox's reservation strip, so every run
// shrank to its text; `overflow-wrap: anywhere` cut ordinary words; the tail rule aimed at `:last-child` (the meta line).
// Every entry must turn its aimed test red.
//
// ⚠️ Not here: the look itself (corners, colours, the avatar beside the last bubble) — checked in a browser at 1440, 1280 and
//    390 px and in Arabic (MCP Playwright, 2026-12-10).

$t = [['file' => 'tests/Feature/TeamChatTest.php', 'filter' => 'lays the conversation out with its own names']];

return [
    [
        'id' => 'DEC10-CHAT-M1',
        'name' => 'The run wrapper wears the layout\'s `vy-tc-item` name again',
        'file' => 'resources/views/livewire/operator/team-chat.blade.php',
        'old' => '<div class="vy-tc-entry">',
        'new' => '<div class="vy-tc-item">',
        'tests' => $t,
    ],
    [
        'id' => 'DEC10-CHAT-M2',
        'name' => 'A bubble may cut a word anywhere again',
        'file' => 'resources/views/livewire/operator/team-chat.blade.php',
        'old' => 'white-space: pre-wrap; overflow-wrap: break-word; word-break: normal;',
        'new' => 'white-space: pre-wrap; overflow-wrap: anywhere; word-break: normal;',
        'tests' => $t,
    ],
    [
        'id' => 'DEC10-CHAT-M3',
        'name' => 'The run no longer spans the stream',
        'file' => 'resources/views/livewire/operator/team-chat.blade.php',
        'old' => 'margin: 6px 0; width: 100%; min-width: 0; }',
        'new' => 'margin: 6px 0; min-width: 0; }',
        'tests' => $t,
    ],
    [
        'id' => 'DEC10-CHAT-M4',
        'name' => 'A message no longer reads in its own direction',
        'file' => 'resources/views/livewire/operator/team-chat.blade.php',
        'old' => '<p class="vy-tc-bubble" dir="auto">',
        'new' => '<p class="vy-tc-bubble">',
        'tests' => $t,
    ],
    [
        'id' => 'DEC10-CHAT-M5',
        'name' => 'The received run\'s opening corner aims at the meta line again',
        'file' => 'resources/views/livewire/operator/team-chat.blade.php',
        'old' => '.vy-tc-run:not(.is-mine) .vy-tc-msg:first-of-type .vy-tc-bubble { border-start-start-radius: 16px; }',
        'new' => '.vy-tc-run:not(.is-mine) .vy-tc-msg:last-child .vy-tc-bubble { border-start-start-radius: 16px; }',
        'tests' => $t,
    ],
];
