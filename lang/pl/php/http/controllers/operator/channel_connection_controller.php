<?php

// I18N-01 — pl translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Ta organizacja jest obecnie tylko do odczytu, więc nic nie zostało zmienione.',
    'not_set_up' => 'Połączenia z kanałami nie są jeszcze włączone, więc nic nie zostało wysłane.',
    'not_connected' => 'Ten obiekt nie jest jeszcze połączony z Channex.',
    'channex_refused' => 'Channex odrzucił żądanie. Tutaj nic nie zostało zmienione; spróbuj ponownie za minutę.',
    'channex_unreachable' => 'Nie udało się połączyć z Channex. Tutaj nic nie zostało zmienione; spróbuj ponownie za minutę.',
    'connect_started' => 'Trwa łączenie obiektu :property z Channex. Potrwa to minutę lub dwie; strona pokaże, gdy się zakończy.',
    'sync_started' => 'Trwa wysyłanie wszystkiego do Channex: dostępności, cen i ograniczeń na najbliższe 500 dni.',
    'sync_once_a_day' => 'Wszystko zostało już wysłane w ciągu ostatnich 24 godzin. Channex pozwala na jedną pełną wysyłkę dziennie; zmiany nadal są wysyłane automatycznie.',
    'refreshed' => 'Lista kanałów została ponownie odczytana z Channex.',
    'unknown_ota' => 'Tego kanału nie ma na liście tego obiektu. Odczytaj listę ponownie i spróbuj jeszcze raz.',
    'ota_on' => 'Kanał został włączony. Otrzymuje teraz dostępność i ceny oraz przesyła tutaj swoje rezerwacje.',
    'ota_off' => 'Kanał został wyłączony. Przestaje otrzymywać dostępność i ceny.',
    'disconnected' => 'Rozłączono. Dla tego obiektu nic więcej nie jest wysyłane do Channex; rezerwacje, które Channex jeszcze prześle, nadal są przyjmowane.',
    'retry_started' => 'Ponawianie importu tej rezerwacji.',
    'nothing_to_retry' => 'Nie ma czego ponawiać: rezerwacja została już zaimportowana albo jest jeszcze automatycznie ponawiana.',
];
