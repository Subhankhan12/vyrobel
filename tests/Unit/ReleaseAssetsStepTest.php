<?php

declare(strict_types=1);

// ⚠️⚠️ D-NPM-ADVISORIES (2026-12-07) — `ops/release.sh stage … --with-assets`, the deliberate public/build rebuild.
//
// These run the script's OWN text under bash — the option loop and the changed-files block, cut out of ops/release.sh as they
// stand — against made-up lists of changed files. No host is contacted and nothing is staged. What is proven:
//   · a package.json / package-lock.json change is still REFUSED without the flag, and accepted with it;
//   · the flag is NARROW: vite.config.*, resources/css/* and resources/js/* are refused even with it;
//   · the flag is refused when no package file changed (nothing to rebuild), as --with-vendor is for the lock;
//   · --with-vendor keeps its own refusal, and both flags may be given together, in either order.
// The host half (rm-then-copy, link counts, every other release's public/build unchanged) was exercised end to end against a
// sandbox copy of the release layout ON THE MAC on 2026-12-07; its lines are checked for presence below.
// ⚠️ The sandbox could not see the host's shell: the first real stage (rel_CY, 2026-12-07) failed on the host at a loop fed by
//    process substitution — the host has no /dev/fd — after the new build was copied and before any check of the live one
//    (nothing live changed: every other release's public/build matched its before-digest). The host script now reads list
//    files only, tested below.

function releaseScript(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/ops/release.sh');
}

/** Run the script's option loop for these arguments; returns [exit, output]. */
function releaseOptions(array $args): array
{
    expect(preg_match('~^(\h*WITH_VENDOR=0; WITH_ASSETS=0\n\h*for opt in "\$\{@:3\}"; do\n.*?\n\h*done)\n~ms', releaseScript(), $m))->toBe(1);
    $bash = 'die() { echo "DIE: $*"; exit 1; }'."\n".'set -- '.implode(' ', array_map('escapeshellarg', $args))."\n".$m[1]."\n".'echo "vendor=$WITH_VENDOR assets=$WITH_ASSETS"';

    return releaseBash($bash);
}

/** Run the script's changed-files block over these paths with these flags; returns [exit, output]. */
function releaseChangedFiles(array $changed, bool $vendor, bool $assets): array
{
    expect(preg_match('~^(\h*LOCK_CHANGED=0; VFILES=0; NPM_CHANGED=0; AFILES=0\n.*?die "the commit being staged has no package-lock\.json")\n~ms', releaseScript(), $m))->toBe(1);
    $work = sys_get_temp_dir().'/vy-release-test-'.bin2hex(random_bytes(4));
    mkdir($work);
    file_put_contents($work.'/changed', implode("\n", $changed).($changed === [] ? '' : "\n"));
    file_put_contents($work.'/deleted', '');
    try {
        $bash = 'die() { echo "DIE: $*"; exit 1; }'."\n"
            .'WORK='.escapeshellarg($work).'; TO=HEAD; WITH_VENDOR='.(int) $vendor.'; WITH_ASSETS='.(int) $assets."\n"
            .'cd '.escapeshellarg(dirname(__DIR__, 2))."\n"
            .$m[1]."\n".'echo "OK lock=$LOCK_CHANGED npm=$NPM_CHANGED"';

        return releaseBash($bash);
    } finally {
        @unlink($work.'/changed');
        @unlink($work.'/deleted');
        @rmdir($work);
    }
}

function releaseBash(string $script): array
{
    $proc = proc_open(['bash', '-c', 'set -euo pipefail'."\n".$script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($proc), trim((string) $out)];
}

it('⚠️ refuses a package-lock.json change without --with-assets, and names the flag', function () {
    [$exit, $out] = releaseChangedFiles(['app/Models/User.php', 'package-lock.json'], vendor: false, assets: false);

    expect($exit)->toBe(1)->and($out)->toContain('DIE: package-lock.json changed')->toContain('stage with --with-assets');
});

it('⚠️ accepts a package.json / package-lock.json change with --with-assets', function () {
    // Exit and output asserted together, so a refusal names its own reason (GitHub's checks: git first refused the
    // container-mounted checkout as another user's, and only "1 is identical to 0" was printed).
    expect(releaseChangedFiles(['package.json', 'package-lock.json', 'resources/views/welcome.blade.php'], vendor: false, assets: true))
        ->toBe([0, 'OK lock=0 npm=1']);
});

it('⚠️ stays narrow: what changes the build itself is refused even with --with-assets', function (string $path) {
    [$exit, $out] = releaseChangedFiles(['package-lock.json', $path], vendor: false, assets: true);

    expect($exit)->toBe(1)->and($out)->toContain('DIE: '.$path.' changed')->toContain('covers a package.json / package-lock.json change only');
})->with(['vite.config.js', 'resources/css/app.css', 'resources/js/app.js']);

it('⚠️ refuses --with-assets when no package file changed — nothing to rebuild', function () {
    [$exit, $out] = releaseChangedFiles(['app/Models/User.php'], vendor: false, assets: true);

    expect($exit)->toBe(1)->and($out)->toContain('DIE: --with-assets was given but neither package.json nor package-lock.json changed');
});

it('keeps --with-vendor its own refusal, and takes both flags together', function () {
    [$exit, $out] = releaseChangedFiles(['composer.lock', 'package-lock.json'], vendor: false, assets: true);
    expect($exit)->toBe(1)->and($out)->toContain('DIE: composer.lock changed')->toContain('--with-vendor');

    expect(releaseChangedFiles(['composer.lock', 'package-lock.json'], vendor: true, assets: true))->toBe([0, 'OK lock=1 npm=1']);
});

it('reads both flags, in either order, and refuses an unknown one', function () {
    expect(releaseOptions(['stage', 'rel_ZZ', '--with-assets', '--with-vendor']))->toBe([0, 'vendor=1 assets=1'])
        ->and(releaseOptions(['stage', 'rel_ZZ', '--with-vendor']))->toBe([0, 'vendor=1 assets=0'])
        ->and(releaseOptions(['stage', 'rel_ZZ']))->toBe([0, 'vendor=0 assets=0']);

    [$exit, $out] = releaseOptions(['stage', 'rel_ZZ', '--with-everything']);
    expect($exit)->toBe(1)->and($out)->toContain('DIE: unknown option: --with-everything');
});

it('keeps the host half of the step: new inodes, the live build kept, every other release digested before and after', function () {
    $script = releaseScript();

    expect($script)
        ->toContain('rm -f \"$NEW/\$f\"; cp -p ~/vy-release-assets/\"\$f\" \"$NEW/\$f\"')
        ->toContain('[ \"\$(stat -c %h \"$NEW/\$f\")\" = 1 ]')
        ->toContain('(cd $CUR/public/build && find . -type f) > ~/vy-release-livebuild.list')
        ->toContain('done < ~/vy-release-livebuild.list')
        ->toContain('[ \$KEPT -gt 0 ] ||')
        ->toContain('cmp -s ~/vy-release-builds.before ~/vy-release-builds.after ||')
        ->toContain('npm audit --package-lock-only')
        ->toContain('COPYFILE_DISABLE=1 tar --no-xattrs -czf "$ATAR" -C "$WORK/newtree" public/build');
});

it('⚠️ keeps process substitution out of the stage\'s host script — the host has no /dev/fd', function () {
    // The script that runs ON THE HOST is the one double-quoted string handed to ssh_ after the payload upload.
    expect(preg_match('#ssh_ "set -euo pipefail\n\h*cd ~/\$ROOT/releases\n(.*?)\n\h*rm -rf ~/vy-release-stage [^\n]*"\n#s', releaseScript(), $m))->toBe(1);
    $host = $m[1];

    // The cut is the right one and holds the steps that matter (a wrong cut would pass on nothing).
    expect($host)
        ->toContain('cp -al $CUR $NEW')
        ->toContain('tar -xzf ~/vy-release-assets.tar.gz -C ~/vy-release-assets')
        ->toContain('done < ~/vy-release-livebuild.list');

    // 🔬 2026-12-07: a loop fed by `< <(…)` passed in the sandbox on the Mac and failed on the host
    //    ('/dev/fd/63: No such file or directory'). A list file works on both.
    expect(substr_count($host, '<('))->toBe(0);
});
