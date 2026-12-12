<?php

declare(strict_types=1);

use App\Services\InboxService;
use App\Support\Messaging\ChatFiles;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Process\Process;

uses(DatabaseTransactions::class);

// ⚠️ D-UPLOAD-LIMITS · the browser's half (2026-11-11, his go). The Inbox and the team chat already check a file against this server's ceilings
// before sending; the owner portal's composer did not, so a file past PHP's request ceiling arrived as nothing and only a 419 could answer.
// Both of its forms (start a conversation, reply) now carry the ceilings and the check. (The behaviour itself is a browser one — proven
// in a browser; this pins that the page carries the REAL numbers and wires every file input to the check.)

it('⚠️ both owner composers check a chosen file in the browser, against the server\'s real ceilings', function () {
    $s = seedScenario(2);
    $a = inboxOwner($s, 'Amara Okafor', 0);
    $marco = operatorUser($s, ['name' => 'Marco Reyes'], 'Hotel Manager');
    $thread = ownerThread($a['owner']);
    app(InboxService::class)->sendOutbound($thread, 'All set.', $marco);

    $limits = ChatFiles::limits();
    $reply = $this->actingAs($a['user'])->get('/owner/messages?c='.$thread->id)->assertOk()->getContent();

    // the check exists once, and every file input in the composer calls it — through the page's $ownerFilePick magic
    // (2026-12-12, D-VY28-UNSAFE-EVAL: Alpine's CSP build cannot reach a global function from an attribute), which runs the check
    expect($reply)->toContain('window.vyOwnerFileCheck')->toContain('data.fileError = window.vyOwnerFileCheck(input, cfg);');
    preg_match_all('/<input type="file" name="attachments\[\]"[^>]*>/', $reply, $inputs);
    expect($inputs[0])->not->toBeEmpty();
    foreach ($inputs[0] as $input) {
        expect($input)->toContain('$ownerFilePick($refs.file, cfg, $data)');
    }

    // the numbers are this server's own — never a literal typed in the page (read back from the page's own `cfg:` value)
    expect(jsLiteralAfter($reply, 'cfg: '))->toMatchArray(['max' => ChatFiles::MAX_FILES, 'mb' => $limits['mb'], 'post' => $limits['post_bytes']]);
    expect($reply)->toContain('x-text="fileError"');

    // and the start-a-conversation composer carries it too
    $start = $this->actingAs($a['user'])->get('/owner/messages?compose='.$marco->id)->assertOk()->getContent();
    expect($start)->toContain('$ownerFilePick($refs.file, cfg, $data)')->and($start)->toContain('x-text="fileError"');
});

it('CONTROL: the page\'s refusal sentences are the Inbox\'s own, with the real megabytes', function () {
    $s = seedScenario(2);
    $a = inboxOwner($s, 'Amara Okafor', 0);
    $thread = ownerThread($a['owner']);

    $html = $this->actingAs($a['user'])->get('/owner/messages?c='.$thread->id)->assertOk()->getContent();

    expect($html)->toContain(':name is over '.ChatFiles::limits()['mb'].' MB.')
        ->and($html)->toContain('Send up to '.ChatFiles::MAX_FILES.' files at a time.');
});

it('refuses a voice note above the shared file ceiling before either composer stages it', function () {
    $recorder = (string) file_get_contents(resource_path('views/partials/chat-media.blade.php'));
    expect($recorder)->toContain('if (blob.size > fileLimitBytes)')
        ->toContain('inbox_action_controller.voice_too_big')
        ->toContain('resolve({ error })');

    foreach (['operator-inbox' => 'cfg', 'team-chat' => 'this.limits'] as $page => $limits) {
        $composer = (string) file_get_contents(resource_path("views/livewire/operator/{$page}.blade.php"));
        expect($composer)->toContain("fileLimitBytes: {$limits}.fileBytes")
            ->toMatch('/if \(r\.error\) \{[^}]*this\.error = r\.error; return; \}\s*this\.rec = \{ state: \'ready\'/')
            ->toContain("if (size > {$limits}.post)");
    }
});

it('accepts exactly the PHP file limit in bytes and refuses one extra byte', function (string $setting, int $bytes) {
    // upload_max_filesize is a per-directory setting. An isolated PHP process can select it without changing this suite's PHP.
    $process = new Process([PHP_BINARY, '-d', 'upload_max_filesize='.$setting, '-d', 'post_max_size=2M', '-r',
        'require $argv[1]; echo json_encode(\App\Support\Messaging\ChatFiles::limits(), JSON_THROW_ON_ERROR);',
        app_path('Support/Messaging/ChatFiles.php'),
    ]);
    $process->mustRun();
    $limits = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    expect($limits['file_bytes'])->toBe($bytes)
        ->and($limits['mb'])->toBe($bytes / 1048576)
        ->and($limits['post_bytes'])->toBe(2 * 1048576 - 65536);

    $rule = ChatFiles::maxFileRule($limits['file_bytes']);
    foreach ([$bytes => true, $bytes + 1 => false] as $size => $fits) {
        $file = UploadedFile::fake()->createWithContent('note.txt', str_repeat('x', $size));
        expect(Validator::make(['file' => $file], ['file' => ['file', $rule]])->passes())->toBe($fits);
    }
})->with(['half a MiB' => ['512K', 524288], 'a byte above half a MiB' => ['524289', 524289], 'one and a half MiB' => ['1536K', 1572864]]);

it('uses the exact file limit and the request budget in every message composer', function () {
    $views = [
        'owner/messages' => ['f.size > cfg.fileBytes', ' > cfg.post'],
        'operator/operator-inbox' => ['file.size > cfg.fileBytes', 'size > cfg.post'],
        'operator/team-chat' => ['file.size > this.limits.fileBytes', 'size > this.limits.post'],
    ];
    foreach ($views as $name => [$file, $post]) {
        $view = (string) file_get_contents(resource_path("views/livewire/{$name}.blade.php"));
        expect($view)->toContain($file, $post);
    }
});
