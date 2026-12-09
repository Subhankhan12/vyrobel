<?php

// I18N-01 — de translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Diese Organisation hat derzeit nur Lesezugriff, daher wurde nichts geändert.',
    'not_set_up' => 'Kanalverbindungen sind noch nicht eingeschaltet, daher wurde nichts gesendet.',
    'not_connected' => 'Diese Unterkunft ist noch nicht mit Channex verbunden.',
    'channex_refused' => 'Channex hat die Anfrage abgelehnt. Hier wurde nichts geändert; bitte versuchen Sie es in einer Minute erneut.',
    'channex_unreachable' => 'Channex war nicht erreichbar. Hier wurde nichts geändert; bitte versuchen Sie es in einer Minute erneut.',
    'connect_started' => 'Unterkunft :property wird mit Channex verbunden. Das dauert ein bis zwei Minuten; die Seite zeigt an, wenn es fertig ist.',
    'sync_started' => 'Es wird jetzt alles an Channex gesendet: Verfügbarkeit, Preise und Einschränkungen für die nächsten 500 Tage.',
    'sync_once_a_day' => 'In den letzten 24 Stunden wurde bereits alles gesendet. Channex erlaubt einen vollständigen Versand pro Tag; Änderungen werden weiterhin automatisch übertragen.',
    'refreshed' => 'Die Kanalliste wurde erneut von Channex abgerufen.',
    'unknown_ota' => 'Dieser Kanal steht nicht in der Liste dieser Unterkunft. Rufen Sie die Liste erneut ab und versuchen Sie es noch einmal.',
    'ota_on' => 'Der Kanal ist eingeschaltet. Er erhält jetzt Verfügbarkeit und Preise und sendet seine Buchungen hierher.',
    'ota_off' => 'Der Kanal ist ausgeschaltet. Er erhält keine Verfügbarkeit und Preise mehr.',
    'disconnected' => 'Getrennt. Für diese Unterkunft wird nichts mehr an Channex gesendet; Buchungen, die Channex noch sendet, werden weiterhin übernommen.',
    'retry_started' => 'Der Import dieser Buchung wird erneut versucht.',
    'nothing_to_retry' => 'Es gibt nichts zu wiederholen: Die Buchung wurde bereits übernommen oder wird noch automatisch erneut versucht.',
];
