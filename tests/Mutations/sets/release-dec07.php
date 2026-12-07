<?php

declare(strict_types=1);

// 2026-12-07 — the release of the Codex small jobs: the narrow public/build step (D-NPM-ADVISORIES) and the hotels card
// that no longer sends a visitor to a calculator that is not built (his word, D-SITE-SMALL's one line).

return [
    [
        'id' => 'REL-ASSETS-M1',
        'name' => 'A package-lock.json change slips through without --with-assets',
        'file' => 'ops/release.sh',
        'old' => '[ "$WITH_ASSETS" = 1 ] || die "$f changed — public/build needs a deliberate rebuild: stage with --with-assets',
        'new' => 'true || die "$f changed — public/build needs a deliberate rebuild: stage with --with-assets',
        'tests' => [['file' => 'tests/Unit/ReleaseAssetsStepTest.php', 'filter' => 'refuses a package-lock.json change without --with-assets']],
    ],
    [
        'id' => 'REL-ASSETS-M2',
        'name' => 'The asset step widens to what changes the build itself',
        'file' => 'ops/release.sh',
        'old' => '            package.json|package-lock.json)',
        'new' => '            package.json|package-lock.json|vite.config.*|resources/css/*|resources/js/*)',
        'tests' => [['file' => 'tests/Unit/ReleaseAssetsStepTest.php', 'filter' => 'stays narrow']],
    ],
    [
        'id' => 'REL-ASSETS-M3',
        'name' => '--with-assets is accepted with nothing to rebuild',
        'file' => 'ops/release.sh',
        'old' => '[ "$WITH_ASSETS" = 0 ] || [ "$NPM_CHANGED" = 1 ] || die',
        'new' => '[ "$WITH_ASSETS" = 0 ] || true || die',
        'tests' => [['file' => 'tests/Unit/ReleaseAssetsStepTest.php', 'filter' => 'refuses --with-assets when no package file changed']],
    ],
    [
        'id' => 'REL-ASSETS-M4',
        'name' => 'An unknown stage option is ignored instead of refused',
        'file' => 'ops/release.sh',
        'old' => '*) die "unknown option: $opt (the only ones are --with-vendor and --with-assets)" ;;',
        'new' => '*) ;;',
        'tests' => [['file' => 'tests/Unit/ReleaseAssetsStepTest.php', 'filter' => 'reads both flags']],
    ],
    [
        'id' => 'REL-ASSETS-M5',
        'name' => 'The host no longer proves the other releases\' public/build unchanged',
        'file' => 'ops/release.sh',
        'old' => 'cmp -s ~/vy-release-builds.before ~/vy-release-builds.after ||',
        'new' => 'true ||',
        'tests' => [['file' => 'tests/Unit/ReleaseAssetsStepTest.php', 'filter' => 'keeps the host half of the step']],
    ],
    [
        'id' => 'REL-ASSETS-M6',
        'name' => 'The host script feeds the live-build loop by process substitution again (the host has no /dev/fd)',
        'file' => 'ops/release.sh',
        'old' => 'done < ~/vy-release-livebuild.list',
        'new' => 'done < <(cd $CUR/public/build && find . -type f)',
        'tests' => [['file' => 'tests/Unit/ReleaseAssetsStepTest.php', 'filter' => 'keeps process substitution out']],
    ],
    [
        'id' => 'REL-ASSETS-M7',
        'name' => 'An empty live-build list passes as if every live file had been checked',
        'file' => 'ops/release.sh',
        'old' => '[ \$KEPT -gt 0 ] ||',
        'new' => 'true ||',
        'tests' => [['file' => 'tests/Unit/ReleaseAssetsStepTest.php', 'filter' => 'keeps the host half of the step']],
    ],
    [
        'id' => 'HOTELS-CALC-M1',
        'name' => 'The hotels card promises the calculator again',
        'file' => 'resources/views/marketing/for-hotels.blade.php',
        'old' => '>Ask us for your number</x-marketing.nav-link>',
        'new' => '>Open the calculator</x-marketing.nav-link>',
        'tests' => [['file' => 'tests/Feature/HotelsCalculatorLinkTest.php', 'filter' => 'no longer promises a calculator']],
    ],
    [
        'id' => 'HOTELS-CALC-M2',
        'name' => 'The hotels card sends the visitor to the calculator placeholder again',
        'file' => 'resources/views/marketing/for-hotels.blade.php',
        'old' => '<x-marketing.nav-link key="contact" fragment="#demo" style="display: inline-flex; align-items: center; gap: 9px; padding: 13px 22px;',
        'new' => '<x-marketing.nav-link key="home" fragment="#calculator" style="display: inline-flex; align-items: center; gap: 9px; padding: 13px 22px;',
        'tests' => [['file' => 'tests/Feature/HotelsCalculatorLinkTest.php', 'filter' => 'offers the true action']],
    ],
];
