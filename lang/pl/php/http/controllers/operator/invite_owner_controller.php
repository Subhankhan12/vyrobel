<?php

// I18N-01 — pl translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Organizacja wstrzymana – zapraszanie osób jest na razie niedostępne.',
    'password_required' => 'Wpisz hasło, aby wysłać zaproszenie.',
    'password_wrong' => 'To hasło jest nieprawidłowe – wpisz hasło używane do logowania.',
    'name_required' => 'Wpisz imię i nazwisko osoby lub nazwę firmy.',
    'email_required' => 'Wpisz adres e-mail, na który zostanie wysłane zaproszenie.',
    'email_invalid' => 'To nie wygląda na adres e-mail.',
    'commission_range' => 'Prowizja musi być liczbą od 0 do 100.',
    'unit_owned_by' => ':unit (właściciel: :owner)',
    'another_owner' => 'inny właściciel',
    'units_already_owned' => '{1}Jednostka :units ma już właściciela. Właściciel jednostki decyduje, komu przysługuje za nią wypłata, więc zaproszenie może obejmować tylko jednostki bez właściciela.|Te jednostki mają już właścicieli: :units. Właściciel jednostki decyduje, komu przysługuje za nią wypłata, więc zaproszenie może obejmować tylko jednostki bez właściciela.|Te jednostki mają już właścicieli: :units. Właściciel jednostki decyduje, komu przysługuje za nią wypłata, więc zaproszenie może obejmować tylko jednostki bez właściciela.',
    'email_cannot_be_invited' => 'Nie można zaprosić tego adresu e-mail – być może ma już konto w systemie Vyrobel.',
    'invite_sent' => 'Wysłano zaproszenie na adres :email.',
    'invite_saved_no_mail' => 'Zapisano zaproszenie dla adresu :email. Vyrobel nie wysyła jeszcze e-maili, więc ta osoba nie została o nim poinformowana.',
    'invite_saved_undeliverable' => 'Zapisano zaproszenie dla adresu :email, ale ten adres nie może odbierać poczty, więc nic nie zostało wysłane. Sprawdź adres, anuluj to zaproszenie i wyślij zaproszenie na właściwy adres.',
    'invite_saved_mail_failed' => 'Zapisano zaproszenie dla adresu :email, ale nie udało się teraz wysłać e-maila, więc ta osoba nie została o nim poinformowana. Za kilka minut użyj przycisku „Wyślij ponownie”.',
];
