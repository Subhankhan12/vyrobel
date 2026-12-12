<?php

/*
|--------------------------------------------------------------------------
| ADMIN 01 · PHASE 3 — PLATFORM CONSOLE: BREAK-GLASS
|--------------------------------------------------------------------------
|
| ⚠️⚠️ SHIPPED DORMANT, SWITCHED ON 2026-09-24 — and the switch is a LITERAL, deliberately not `env()`. Break-glass turns "someone
| guessed the admin password" into "someone can read a hotel's guests", so it must not go live while the
| production admin's password is still the known default (ADMIN 02: `Hash::check('123456', <admin hash>)` must
| return FALSE first). Turning it on is therefore a REVIEWED, SEPARATE DEPLOY that changes `false` to `true`
| here — never a value somebody edits on the host, and never a runtime setting (L14: production caches config).
|
| While it is false: every break-glass entry point answers 404, the console shows no button, and a leftover
| session key is ignored and cleared — the same dormant pattern the social providers used before their
| credentials existed.
|
*/

return [
    'break_glass' => [
        // ⚠️ SWITCHED ON 2026-09-24 (ADMIN 03 #0) — the founder changed the admin password in the browser and the host
        //    check `Hash::check('123456', <admin hash>)` returned FALSE (the same instrument read TRUE earlier that day,
        //    so it can say both). Turning it back off is this one literal and a deploy.
        'enabled' => true,

        // The time box. A session ends by itself at expiry — enforced on every request, not by a cron.
        'minutes' => 30,
    ],

    /*
    | 2026-12-12 — DEC-5 "C": the AUTOMATIC clean-up of abandoned signups (his ruling 2026-11-13 "B now, C later"; built on his
    | word of 2026-12-12). A real customer organisation that is abandoned (PlatformCustomers' bucket: older than 30 days, nobody
    | confirmed an email, nobody ever signed in) is first WARNED by email, and deleted `grace_days` later through the console's
    | own guarded delete (OrganizationDeletion) if it is still abandoned. Never an internal, locked or protected organisation.
    |
    | ⚠️⚠️ SHIPPED SWITCHED OFF, and the switch is a LITERAL like break-glass's — never `env()`: turning on a job that deletes
    | organisations and emails people is a reviewed, separate deploy on HIS word (hard rule 4: only he deletes an organisation on
    | production). While it is false the scheduled run does nothing; `php artisan signups:purge-abandoned --dry-run` shows what
    | it WOULD do (counts and ids only — it sends and deletes nothing).
    */
    'abandoned_purge' => [
        'enabled' => false,

        'grace_days' => 14,
    ],
];
