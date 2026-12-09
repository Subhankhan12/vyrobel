<?php

// I18N-01 — ro translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Linkul de plată este pregătit — copiați-l mai jos și trimiteți-l oaspetelui. Plata apare aici imediat ce Stripe o confirmă.',
    'card_link_nothing_due' => 'Nu există nimic de plată pentru această rezervare, așa că nu este nevoie de un link de plată.',
    'card_link_over_balance' => 'Un link de plată poate fi cel mult pentru suma rămasă de plată: :amount.',
    'card_link_no_stripe' => 'Plățile cu cardul necesită ca contul Stripe al acestei organizații să fie configurat și aprobat („Facturare → plăți cu cardul”). Între timp, înregistrați numerar sau un transfer bancar.',
    'card_link_failed' => 'Nu am putut crea acum linkul de plată — încercați din nou peste un minut.',
    'card_link_processing' => 'O plată cu cardul pentru această rezervare este deja în curs de procesare. Rezultatul va apărea aici în curând.',
    'card_link_emailed' => 'Linkul a fost trimis și pe e-mail oaspetelui.',
    'card_link_email_full_only' => 'Nu a fost trimis pe e-mail: e-mailul indică soldul integral, așa că se trimite doar împreună cu un link pentru soldul integral.',
    'card_link_email_no_address' => 'Nu a fost trimis pe e-mail: oaspetele nu are o adresă de e-mail înregistrată.',
    'card_link_email_turned_off' => 'Nu a fost trimis pe e-mail: e-mailurile de plată sunt dezactivate pentru această proprietate sau de către oaspete.',
    'card_link_email_mail_off' => 'Nu a fost trimis pe e-mail: trimiterea e-mailurilor este deocamdată dezactivată pe acest server — trimiteți dumneavoastră linkul.',
    'payment_amount_invalid' => 'Introduceți o sumă de plată mai mare decât zero.',
    'payment_recorded' => 'Plata a fost înregistrată.',
    'charge_amount_invalid' => 'Introduceți o sumă a debitului mai mare decât zero.',
    'charge_added' => 'Debitul a fost adăugat.',
    'refund_only_settled' => 'Doar o plată finalizată poate fi rambursată.',
    'already_fully_refunded' => 'Această plată a fost deja rambursată integral.',
    'refund_amount_invalid' => 'Introduceți o sumă de rambursat mai mare decât zero.',
    'refund_exceeds' => 'Rambursarea a fost refuzată — pentru această plată se mai pot rambursa doar :amount :currency.',
    'refund_issued' => 'Rambursarea a fost efectuată.',
    'billed_to_account' => 'Facturat către :account. Soldul rămâne de plată până când este achitat.',
    'returned_to_guest' => 'Mutat înapoi pe nota de plată a oaspetelui.',
    'hold_released' => 'Preautorizarea a fost eliberată — suma blocată pe cardul oaspetelui a fost deblocată și nu s-a debitat nimic.',
];
