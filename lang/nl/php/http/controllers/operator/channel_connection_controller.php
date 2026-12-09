<?php

// I18N-01 — nl translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Deze organisatie is op dit moment alleen-lezen, dus er is niets gewijzigd.',
    'not_set_up' => 'Kanaalkoppelingen staan nog niet aan, dus er is niets verstuurd.',
    'not_connected' => 'Deze accommodatie is nog niet gekoppeld met Channex.',
    'channex_refused' => 'Channex heeft het verzoek geweigerd. Hier is niets gewijzigd; probeer het over een minuut opnieuw.',
    'channex_unreachable' => 'Channex is niet bereikbaar. Hier is niets gewijzigd; probeer het over een minuut opnieuw.',
    'connect_started' => 'Accommodatie :property wordt gekoppeld met Channex. Dit duurt een minuut of twee; de pagina laat zien wanneer het klaar is.',
    'sync_started' => 'Alles wordt nu naar Channex verstuurd: beschikbaarheid, prijzen en beperkingen voor de komende 500 dagen.',
    'sync_once_a_day' => 'Alles is in de afgelopen 24 uur al verstuurd. Channex staat één volledige verzending per dag toe; wijzigingen gaan gewoon vanzelf door.',
    'refreshed' => 'De kanaallijst is opnieuw uit Channex gelezen.',
    'unknown_ota' => 'Dat kanaal staat niet in de lijst van deze accommodatie. Lees de lijst opnieuw en probeer het nog eens.',
    'ota_on' => 'Het kanaal staat aan. Het krijgt nu beschikbaarheid en prijzen, en stuurt zijn reserveringen hierheen.',
    'ota_off' => 'Het kanaal staat uit. Het krijgt geen beschikbaarheid en prijzen meer.',
    'disconnected' => 'Ontkoppeld. Er wordt niets meer naar Channex verstuurd voor deze accommodatie; reserveringen die Channex nog stuurt, worden nog steeds aangenomen.',
    'retry_started' => 'Die reservering wordt opnieuw geprobeerd.',
    'nothing_to_retry' => 'Er is niets om opnieuw te proberen: de reservering is al binnen, of wordt nog vanzelf opnieuw geprobeerd.',
];
