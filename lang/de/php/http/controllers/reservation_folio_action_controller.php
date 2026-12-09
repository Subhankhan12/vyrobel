<?php

// I18N-01 — de translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Zahlungslink bereit — kopieren Sie ihn unten und senden Sie ihn an den Gast. Die Zahlung erscheint hier, sobald Stripe sie bestätigt.',
    'card_link_nothing_due' => 'Für diese Buchung ist nichts offen, daher gibt es nichts, wofür ein Zahlungslink erstellt werden könnte.',
    'card_link_over_balance' => 'Ein Zahlungslink kann höchstens über den noch offenen Betrag lauten: :amount.',
    'card_link_no_stripe' => 'Kartenzahlungen erfordern, dass das Stripe-Konto dieser Organisation eingerichtet und freigegeben ist (Abrechnung → Kartenzahlungen). Erfassen Sie bis dahin Bargeld oder eine Banküberweisung.',
    'card_link_failed' => 'Der Zahlungslink konnte gerade nicht erstellt werden — bitte versuchen Sie es in einer Minute erneut.',
    'card_link_processing' => 'Eine Kartenzahlung für diese Buchung wird bereits verarbeitet. Das Ergebnis erscheint in Kürze hier.',
    'card_link_emailed' => 'Er wurde dem Gast auch per E-Mail gesendet.',
    'card_link_email_full_only' => 'Er wurde nicht per E-Mail gesendet: Die E-Mail nennt den vollständigen Saldo, daher wird sie nur mit einem Link über den vollständigen Saldo verschickt.',
    'card_link_email_no_address' => 'Er wurde nicht per E-Mail gesendet: Für den Gast ist keine E-Mail-Adresse hinterlegt.',
    'card_link_email_turned_off' => 'Er wurde nicht per E-Mail gesendet: Zahlungs-E-Mails sind für diese Unterkunft oder vom Gast ausgeschaltet.',
    'card_link_email_mail_off' => 'Er wurde nicht per E-Mail gesendet: E-Mails sind auf diesem Server vorerst ausgeschaltet — senden Sie den Link selbst.',
    'payment_amount_invalid' => 'Geben Sie einen Zahlungsbetrag größer als null ein.',
    'payment_recorded' => 'Zahlung erfasst.',
    'charge_amount_invalid' => 'Geben Sie einen Postenbetrag größer als null ein.',
    'charge_added' => 'Posten hinzugefügt.',
    'refund_only_settled' => 'Nur eine beglichene Zahlung kann erstattet werden.',
    'already_fully_refunded' => 'Diese Zahlung wurde bereits vollständig erstattet.',
    'refund_amount_invalid' => 'Geben Sie einen Erstattungsbetrag größer als null ein.',
    'refund_exceeds' => 'Die Rückerstattung wurde abgelehnt — für diese Zahlung sind nur noch :amount :currency erstattungsfähig.',
    'refund_issued' => 'Rückerstattung ausgeführt.',
    'billed_to_account' => 'Auf :account abgerechnet. Der Saldo bleibt offen, bis die Zahlung eingeht.',
    'returned_to_guest' => 'Zurück auf das Folio des Gastes übertragen.',
    'hold_released' => 'Vorautorisierung freigegeben — die Karte des Gastes ist wieder frei, es wurde nichts belastet.',
];
