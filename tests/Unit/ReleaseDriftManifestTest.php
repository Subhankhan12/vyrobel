<?php

declare(strict_types=1);

it('checks deployable neighbours for drift and omits Markdown excluded from the release payload', function () {
    $script = (string) file_get_contents(dirname(__DIR__, 2).'/ops/release.sh');

    // Read the two stage filters without invoking the release script or contacting the host.
    expect(preg_match('~^\h*grep -vE \'([^\']+)\' "\$WORK/changed" > "\$WORK/ship"~m', $script, $shipping))->toBe(1);
    expect(preg_match('~^\h*\(cd "\$WORK/tree" && find \. -type f (.+?) -print0~m', $script, $manifest))->toBe(1);
    preg_match_all('~! -(name|path) \'([^\']+)\'~', $manifest[1], $exclusions, PREG_SET_ORDER);

    foreach ([
        'ops/i18n/CONVERSION.md' => false,
        'ops/i18n/scan.php' => true,
        'resources/fonts/pdf/README.md' => false,
        'resources/fonts/pdf/VyrobelThaiSans-Regular.ttf' => true,
    ] as $path => $deployable) {
        $inPayload = preg_match('~'.$shipping[1].'~', $path) === 0;
        $inManifest = true;
        foreach ($exclusions as [, $kind, $glob]) {
            if (fnmatch($glob, $kind === 'name' ? basename($path) : './'.$path)) {
                $inManifest = false;
                break;
            }
        }

        expect($inPayload)->toBe($deployable, $path)
            ->and($inManifest)->toBe($inPayload, $path);
    }
});
