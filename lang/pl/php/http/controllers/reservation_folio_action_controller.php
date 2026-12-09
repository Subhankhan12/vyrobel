<?php

// I18N-01 — pl translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Link do płatności jest gotowy – skopiuj go poniżej i wyślij gościowi. Płatność pojawi się tutaj, gdy Stripe ją potwierdzi.',
    'card_link_nothing_due' => 'W tej rezerwacji nie ma nic do zapłaty, więc nie ma potrzeby tworzenia linku do płatności.',
    'card_link_over_balance' => 'Link do płatności może opiewać najwyżej na kwotę pozostałą do zapłaty: :amount.',
    'card_link_no_stripe' => 'Płatności kartą wymagają skonfigurowanego i zatwierdzonego konta Stripe tej organizacji („Subskrypcja → płatności kartą”). Do tego czasu rejestruj gotówkę lub przelew bankowy.',
    'card_link_failed' => 'Nie udało się teraz utworzyć linku do płatności – spróbuj ponownie za minutę.',
    'card_link_processing' => 'Płatność kartą za tę rezerwację jest już przetwarzana. Wynik wkrótce pojawi się tutaj.',
    'card_link_emailed' => 'Link wysłano też do gościa e-mailem.',
    'card_link_email_full_only' => 'Nie wysłano e-mailem: wiadomość podaje pełne saldo, więc jest wysyłana tylko z linkiem na pełne saldo.',
    'card_link_email_no_address' => 'Nie wysłano e-mailem: gość nie ma zapisanego adresu e-mail.',
    'card_link_email_turned_off' => 'Nie wysłano e-mailem: e-maile o płatnościach są wyłączone dla tego obiektu lub przez gościa.',
    'card_link_email_mail_off' => 'Nie wysłano e-mailem: wysyłka e-maili jest na razie wyłączona na tym serwerze – wyślij link samodzielnie.',
    'payment_amount_invalid' => 'Wpisz kwotę płatności większą od zera.',
    'payment_recorded' => 'Zarejestrowano płatność.',
    'charge_amount_invalid' => 'Wpisz kwotę obciążenia większą od zera.',
    'charge_added' => 'Dodano obciążenie.',
    'refund_only_settled' => 'Zwrot jest możliwy tylko dla rozliczonej płatności.',
    'already_fully_refunded' => 'Ta płatność została już w całości zwrócona.',
    'refund_amount_invalid' => 'Wpisz kwotę zwrotu większą od zera.',
    'refund_exceeds' => 'Odmowa zwrotu – z tej płatności można jeszcze zwrócić tylko :amount :currency.',
    'refund_issued' => 'Wykonano zwrot.',
    'billed_to_account' => 'Obciążono konto firmowe: :account. Saldo pozostaje do zapłaty, dopóki firma go nie ureguluje.',
    'returned_to_guest' => 'Przywrócono do folio gościa.',
    'hold_released' => 'Preautoryzacja zwolniona – środki na karcie gościa zostały zwolnione, a żadna kwota nie została pobrana.',
];
