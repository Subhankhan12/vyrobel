<?php

// I18N-01 — et translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Makselink on valmis — kopeerige see allpool ja saatke külalisele. Makse ilmub siia, kui Stripe on selle kinnitanud.',
    'card_link_nothing_due' => 'Selle broneeringu eest pole midagi tasuda, seega pole millegi jaoks makselinki luua.',
    'card_link_over_balance' => 'Makselink saab olla kuni tasumata summa ulatuses: :amount.',
    'card_link_no_stripe' => 'Kaardimaksete jaoks peab selle organisatsiooni Stripe’i konto olema seadistatud ja kinnitatud (Arveldus → kaardimaksed). Seni registreerige sularaha või pangaülekanne.',
    'card_link_failed' => 'Makselinki ei õnnestunud praegu luua — proovige minuti pärast uuesti.',
    'card_link_processing' => 'Selle broneeringu kaardimakse on juba töötlemisel. Tulemus ilmub siia peagi.',
    'card_link_emailed' => 'Link saadeti ka külalisele e-postiga.',
    'card_link_email_full_only' => 'Linki ei saadetud e-postiga: e-kirjas on märgitud kogu tasumata summa, seega saadetakse see ainult kogu summa makselingiga.',
    'card_link_email_no_address' => 'Linki ei saadetud e-postiga: külalise e-posti aadress puudub.',
    'card_link_email_turned_off' => 'Linki ei saadetud e-postiga: makseteemalised e-kirjad on selle majutusasutuse jaoks või külalise poolt välja lülitatud.',
    'card_link_email_mail_off' => 'Linki ei saadetud e-postiga: e-kirjade saatmine on selles serveris praegu välja lülitatud — saatke link ise.',
    'payment_amount_invalid' => 'Sisestage nullist suurem makse summa.',
    'payment_recorded' => 'Makse on registreeritud.',
    'charge_amount_invalid' => 'Sisestage nullist suurem tasu summa.',
    'charge_added' => 'Tasu on lisatud.',
    'refund_only_settled' => 'Tagasi saab maksta ainult laekunud makse.',
    'already_fully_refunded' => 'See makse on juba täielikult tagasi makstud.',
    'refund_amount_invalid' => 'Sisestage nullist suurem tagasimakse summa.',
    'refund_exceeds' => 'Tagasimakse lükati tagasi — selle makse alusel saab veel tagasi maksta ainult :amount :currency.',
    'refund_issued' => 'Tagasimakse on tehtud.',
    'billed_to_account' => 'Arve on esitatud kontole :account. Tasumata summa jääb alles, kuni arve on tasutud.',
    'returned_to_guest' => 'Tagastatud külalise foliole.',
    'hold_released' => 'Eelautoriseerimine on vabastatud — külalise kaart vabastati ja midagi ei debiteeritud.',
];
