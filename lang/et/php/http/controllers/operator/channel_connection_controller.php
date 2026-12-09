<?php

// I18N-01 — et translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'See organisatsioon on praegu ainult vaatamiseks, seega midagi ei muudetud.',
    'not_set_up' => 'Kanaliühendused pole veel sisse lülitatud, seega midagi ei saadetud.',
    'not_connected' => 'See majutusasutus pole veel Channexiga ühendatud.',
    'channex_refused' => 'Channex lükkas päringu tagasi. Siin ei muudetud midagi; proovige minuti pärast uuesti.',
    'channex_unreachable' => 'Channexiga ei saadud ühendust. Siin ei muudetud midagi; proovige minuti pärast uuesti.',
    'connect_started' => 'Majutusasutus :property ühendatakse Channexiga. See võtab minut või paar; leht näitab, kui see on valmis.',
    'sync_started' => 'Kõik saadetakse nüüd Channexisse: järgmise 500 päeva saadavus, hinnad ja piirangud.',
    'sync_once_a_day' => 'Kõik on viimase 24 tunni jooksul juba saadetud. Channex lubab ühe täieliku saatmise päevas; muudatusi saadetakse jätkuvalt automaatselt.',
    'refreshed' => 'Kanalite loend loeti Channexist uuesti.',
    'unknown_ota' => 'Seda kanalit pole selle majutusasutuse loendis. Lugege loend uuesti ja proovige siis uuesti.',
    'ota_on' => 'Kanal on sisse lülitatud. See saab nüüd saadavuse ja hinnad ning saadab oma broneeringud siia.',
    'ota_off' => 'Kanal on välja lülitatud. See ei saa enam saadavust ega hindu.',
    'disconnected' => 'Ühendus katkestatud. Selle majutusasutuse kohta ei saadeta Channexisse enam midagi; broneeringud, mida Channex veel saadab, võetakse endiselt vastu.',
    'retry_started' => 'Selle broneeringu importi proovitakse uuesti.',
    'nothing_to_retry' => 'Midagi pole uuesti proovida: broneering on juba sees või proovitakse seda automaatselt uuesti.',
];
