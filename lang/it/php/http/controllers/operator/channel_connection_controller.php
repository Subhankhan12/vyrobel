<?php

// I18N-01 — it translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Questa organizzazione è al momento in sola lettura, quindi non è stato modificato nulla.',
    'not_set_up' => 'Le connessioni ai canali non sono ancora attive, quindi non è stato inviato nulla.',
    'not_connected' => 'Questa struttura non è ancora connessa a Channex.',
    'channex_refused' => 'Channex ha rifiutato la richiesta. Qui non è stato modificato nulla; riprovare tra un minuto.',
    'channex_unreachable' => 'Impossibile raggiungere Channex. Qui non è stato modificato nulla; riprovare tra un minuto.',
    'connect_started' => 'Connessione della struttura :property a Channex in corso. Ci vogliono uno o due minuti; la pagina mostra quando è terminata.',
    'sync_started' => 'Invio di tutti i dati a Channex in corso: disponibilità, prezzi e restrizioni per i prossimi 500 giorni.',
    'sync_once_a_day' => 'Tutto è già stato inviato nelle ultime 24 ore. Channex consente un solo invio completo al giorno; le modifiche continuano a essere inviate in automatico.',
    'refreshed' => 'L’elenco dei canali è stato riletto da Channex.',
    'unknown_ota' => 'Quel canale non è nell’elenco di questa struttura. Rileggere l’elenco e riprovare.',
    'ota_on' => 'Il canale è attivo. Ora riceve disponibilità e prezzi e invia qui le sue prenotazioni.',
    'ota_off' => 'Il canale è disattivato. Smette di ricevere disponibilità e prezzi.',
    'disconnected' => 'Disconnessa. Non verrà più inviato nulla a Channex per questa struttura; le prenotazioni che Channex invia ancora continuano a essere acquisite.',
    'retry_started' => 'Nuovo tentativo in corso per quella prenotazione.',
    'nothing_to_retry' => 'Non c’è nulla da riprovare: la prenotazione è già stata acquisita oppure viene ancora ritentata in automatico.',
];
