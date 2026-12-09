<?php

// I18N-01 — ro translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'Plata abonamentului a eșuat',
    'preheader' => 'Plătiți factura restantă înainte de :date pentru a păstra accesul complet.',
    'heading' => 'Plata abonamentului a eșuat',
    'body' => 'Nu am putut încasa plata abonamentului pentru organizația :organization. Totul funcționează în continuare până la :date, iar între timp Stripe va încerca din nou să debiteze cardul. De asemenea, puteți plăti direct factura restantă din pagina „Facturare”, cu același card sau cu unul nou.',
    'after' => 'Dacă plata nu trece până atunci, organizația trece în modul doar în citire: veți putea vedea în continuare totul și face check-out-ul oaspeților cazați, dar rezervările noi, editările și pagina publică de rezervări se opresc până când factura este plătită.',
    'cta' => 'Plată factură',
    'why' => 'Primiți acest e-mail deoarece puteți gestiona facturarea pentru această organizație.',
];
