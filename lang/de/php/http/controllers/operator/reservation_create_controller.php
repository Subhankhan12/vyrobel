<?php

// I18N-01 — de translation of lang/en/php/http/controllers/operator/reservation_create_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Ihre Organisation ist pausiert (nur Lesezugriff) — neue Buchungen sind deaktiviert, bis Sie die Organisation fortsetzen. Fortsetzen können Sie unter „Abrechnung“.',
    'invalid_dates' => 'Wählen Sie ein gültiges Anreise- und Abreisedatum.',
    'too_many_nights' => 'Eine Buchung kann höchstens :max Nächte umfassen — wählen Sie einen kürzeren Aufenthalt.',
    'choose_room_and_unit' => 'Wählen Sie für den Aufenthalt ein Zimmer und eine bestimmte Einheit.',
    'room_type_unavailable' => 'Diese Zimmerkategorie ist nicht verfügbar.',
    'room_not_free_or_unpriced' => 'Dieses Zimmer ist nicht frei oder hat nicht für jede Nacht in diesem Zeitraum einen Preis. Wählen Sie erneut eine Einheit aus der Liste.',
    'unit_no_longer_free' => 'Diese Einheit ist in diesem Zeitraum nicht mehr frei — wählen Sie eine andere.',
    'card_coming_soon' => 'Kartenzahlungen sind bald verfügbar — nehmen Sie jetzt Bargeld oder eine Banküberweisung an, oder erfassen Sie die Zahlung später im Folio.',
    'no_payment_permission' => 'Sie haben keine Berechtigung, eine Zahlung zu erfassen.',
    'invalid_payment_amount' => 'Geben Sie einen gültigen Zahlungsbetrag ein, z. B. 150 oder 150.00.',
    'nightly_rate_not_allowed' => 'Es wurde nichts gebucht — nur jemand, der Preise verwaltet, kann den Preis pro Nacht einer Buchung ändern. Buchen Sie zum angezeigten Preis.',
    'unpriced_needs_rate' => 'Es wurde nichts gebucht — unter „Preise & Verfügbarkeit“ gibt es für diese Nächte keinen Preis. Geben Sie einen Preis pro Nacht für diese Buchung ein, oder legen Sie zuerst unter „Preise & Verfügbarkeit“ einen Preis fest.',
    'invalid_nightly_rate' => 'Es wurde nichts gebucht — geben Sie den Preis pro Nacht als Betrag über null und bis höchstens :max ein, z. B. 120 oder 120.50.',
    'choose_override_reason' => 'Wählen Sie einen Grund aus der Liste, um trotzdem zu buchen.',
    'override_note_required' => 'Geben Sie den Grund in der Notiz an — bei „Sonstiges“ ist das erforderlich.',
    'dates_restricted' => 'Diese Buchung wurde nicht angelegt — für diesen Zeitraum gelten Einschränkungen. Buchen Sie trotzdem mit einem Grund unten, oder ändern Sie den Zeitraum in Schritt 1.',
    'unit_just_taken' => 'Diese Einheit wurde gerade für diesen Zeitraum vergeben — es wurde nichts gebucht. Wählen Sie eine andere.',
    'reservation_created' => 'Buchung :reference angelegt.',
    'credit_applied' => 'Guthaben angerechnet: :amount.',
    'recorded_as_paid' => ':amount als bezahlt erfasst.',
    'walk_in_checked_in' => 'Walk-in :reference eingecheckt.',
    'walk_in_created' => 'Walk-in :reference angelegt.',
    'guest_not_found' => 'Dieser Gast wurde nicht gefunden — bitte suchen Sie erneut.',
    'choose_or_name_guest' => 'Wählen Sie einen bestehenden Gast, oder geben Sie einen Namen für einen neuen Gast ein.',
    'invalid_guest_email' => 'Die E-Mail-Adresse des Gastes ist ungültig.',
    'guest_email_exists' => 'Es gibt bereits einen Gast mit dieser E-Mail-Adresse (:name). Geben Sie die E-Mail-Adresse erneut ein und wählen Sie „Diesen Gast verwenden“ oder „Neuen Gast anlegen“.',
];
