<?php

use App\Support\Messaging\ChatFiles;

// 2026-12-08 · D-UPLOAD-MESSAGE-WORDING — the message composers' limit sentences (Inbox, team chat, owner messages, the voice
// recorder) printed the raw figure: "0.0625 MB" at a 64 KB file limit, and the request budget floored to whole MB, "over 0 MB"
// below 1 MB. One rule now says every size limit (ChatFiles::limitFigure / limitSentence): from 1 MB up in MB with at most
// one decimal, below 1 MB in whole KB, rounded DOWN (never more than the server takes) and never 0. Production's limits
// (10 MB a file) read as before: "10 MB".

it('says a limit in MB from 1 MB up — at most one decimal, rounded down — and in whole KB below', function (int $bytes, string $unit, string $figure) {
    expect(ChatFiles::limitFigure($bytes))->toBe(['unit' => $unit, 'figure' => $figure]);
})->with([
    'our 10 MB' => [10 * 1048576, 'mb', '10'],
    'PHP default 2 MB' => [2 * 1048576, 'mb', '2'],
    'exactly 1 MB' => [1048576, 'mb', '1'],
    '1536K = 1.5 MB' => [1572864, 'mb', '1.5'],
    '1500K = 1.46 MB, rounded down' => [1536000, 'mb', '1.4'],
    '9.99 MB, rounded down' => [10475274, 'mb', '9.9'],
    'a request budget of 8 MB less 64 KB' => [8 * 1048576 - 65536, 'mb', '7.9'],
    'one byte under 1 MB' => [1048575, 'kb', '1023'],
    'a request budget of 1 MB less 64 KB (was "over 0 MB")' => [1048576 - 65536, 'kb', '960'],
    'half a MiB' => [524288, 'kb', '512'],
    '64 KB (was "0.0625 MB")' => [65536, 'kb', '64'],
    '1 KB' => [1024, 'kb', '1'],
]);

it('never says 0 — a limit under 1 KB is said as 1 KB', function (int $bytes) {
    expect(ChatFiles::limitFigure($bytes))->toBe(['unit' => 'kb', 'figure' => '1']);
})->with([0, 1, 1023]);

it('writes the decimal in the reader’s own way', function () {
    app()->setLocale('de');
    expect(ChatFiles::limitFigure(1572864)['figure'])->toBe('1,5')
        ->and(ChatFiles::limitFigure(10 * 1048576)['figure'])->toBe('10');
});

it('picks the MB sentence from 1 MB up and the KB sentence below, each with its own words', function () {
    $say = fn (int $bytes, string $mbKey, string $kbKey, array $replace = [], string $name = 'mb'): string => ChatFiles::limitSentence($bytes, $mbKey, $kbKey, $replace, $name);

    expect($say(10 * 1048576, 'php/http/controllers/operator/inbox_action_controller.attachment_too_big', 'php/support/messaging/chat_files.file_up_to_kb'))
        ->toBe('Each file can be up to 10 MB.')
        ->and($say(1536000, 'php/http/controllers/operator/inbox_action_controller.attachment_too_big', 'php/support/messaging/chat_files.file_up_to_kb'))
        ->toBe('Each file can be up to 1.4 MB.')
        ->and($say(65536, 'php/http/controllers/operator/inbox_action_controller.attachment_too_big', 'php/support/messaging/chat_files.file_up_to_kb'))
        ->toBe('Each file can be up to 64 KB.')
        ->and($say(65536, 'php/http/controllers/operator/inbox_action_controller.attachment_unreadable', 'php/support/messaging/chat_files.file_unreadable_kb'))
        ->toBe('That file could not be read — files can be up to 64 KB. Choose it again.')
        ->and($say(65536, 'php/http/controllers/operator/inbox_action_controller.voice_too_big', 'php/support/messaging/chat_files.voice_up_to_kb'))
        ->toBe('A voice note can be up to 64 KB.')
        // team chat's own sentences name the figure :size
        ->and($say(1572864, 'php/http/controllers/operator/team_chat_controller.file_too_big', 'php/support/messaging/chat_files.file_up_to_kb', [], 'size'))
        ->toBe('Each file can be up to 1.5 MB.')
        // the page's sentences keep :name for the script to fill
        ->and($say(65536, 'livewire/operator/operator-inbox.file_too_large', 'php/support/messaging/chat_files.file_over_kb', ['name' => ':name']))
        ->toBe(':name is over 64 KB.')
        ->and($say(1048576 - 65536, 'livewire/operator/operator-inbox.files_over_limit', 'php/support/messaging/chat_files.files_over_kb'))
        ->toBe('Together these files are over 960 KB — send fewer at a time.')
        ->and($say(8 * 1048576 - 65536, 'livewire/operator/team-chat.files_too_big_together', 'php/support/messaging/chat_files.files_over_kb'))
        ->toBe('Together these files are over 7.9 MB — send fewer at a time.');
});

// ⚠️ The pages used to work the figure out in the browser (cfg.mb, `/ 1048576`, Math.floor) — each its own rule, and the one
//    that printed "over 0 MB". Every composer now gets its sentences finished by ChatFiles::limitSentence; only a file's :name
//    is filled in by the script.
it('leaves no message composer working out a size figure of its own', function () {
    foreach (['livewire/operator/team-chat', 'livewire/operator/operator-inbox', 'livewire/owner/messages', 'partials/chat-media'] as $view) {
        $source = (string) file_get_contents(resource_path("views/{$view}.blade.php"));
        expect(str_contains($source, '1048576'))->toBeFalse("{$view} still divides by 1048576")
            ->and(str_contains($source, "replace(':mb'"))->toBeFalse("{$view} still fills :mb in the browser")
            ->and(str_contains($source, 'x-text="limits.mb"'))->toBeFalse("{$view} still prints the raw figure");
    }
    foreach (['Operator/InboxActionController', 'Operator/TeamChatController', 'Owner/OwnerMessageActionController'] as $controller) {
        $source = (string) file_get_contents(app_path("Http/Controllers/{$controller}.php"));
        expect(preg_match('/=> \\$mb\\]/', $source))->toBe(0, "{$controller} still passes the raw figure");
    }
});

it('gives the team chat page its sentences finished, with this server’s figure', function () {
    $s = seedScenario(2);
    $desk = operatorUser($s, ['name' => 'Desk Person'], 'Front Desk');
    $limits = ChatFiles::limits();
    $file = ChatFiles::limitFigure($limits['file_bytes']);

    $html = (string) $this->actingAs($desk)->get(route('app.inbox.team'))->assertOk()->getContent();

    $over = $file['unit'] === 'mb' ? ':name is over '.$file['figure'].' MB.' : ':name is over '.$file['figure'].' KB.';
    expect($html)->toContain($over)
        ->and($html)->toContain(' files of '.$file['figure'].($file['unit'] === 'mb' ? ' MB' : ' KB'))
        ->and($html)->not->toContain(':name is over :mb MB.');
});
