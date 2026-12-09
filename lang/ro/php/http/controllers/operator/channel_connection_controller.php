<?php

// I18N-01 — ro translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Această organizație este acum doar în citire, așa că nu s-a modificat nimic.',
    'not_set_up' => 'Conexiunile canalelor nu sunt încă activate, așa că nu s-a trimis nimic.',
    'not_connected' => 'Această proprietate nu este încă conectată la Channex.',
    'channex_refused' => 'Channex a refuzat solicitarea. Nu s-a modificat nimic aici; încercați din nou peste un minut.',
    'channex_unreachable' => 'Channex nu a putut fi contactat. Nu s-a modificat nimic aici; încercați din nou peste un minut.',
    'connect_started' => 'Proprietatea :property se conectează la Channex. Durează un minut sau două; pagina arată când s-a terminat.',
    'sync_started' => 'Se transmite acum totul către Channex: disponibilitatea, prețurile și restricțiile pentru următoarele 500 de zile.',
    'sync_once_a_day' => 'Totul a fost deja transmis în ultimele 24 de ore. Channex permite o singură transmitere completă pe zi; modificările continuă să fie transmise automat.',
    'refreshed' => 'Lista canalelor a fost recitită din Channex.',
    'unknown_ota' => 'Canalul nu se află în lista acestei proprietăți. Recitiți lista și încercați din nou.',
    'ota_on' => 'Canalul a fost activat. Acum primește disponibilitatea și prețurile și trimite rezervările lui aici.',
    'ota_off' => 'Canalul a fost dezactivat. Nu mai primește disponibilitatea și prețurile.',
    'disconnected' => 'Deconectată. Nu se mai trimite nimic către Channex pentru această proprietate; rezervările pe care Channex le mai trimite sunt în continuare preluate.',
    'retry_started' => 'Se reîncearcă importul rezervării.',
    'nothing_to_retry' => 'Nu este nimic de reîncercat: rezervarea a fost deja importată sau este încă reîncercată automat.',
];
