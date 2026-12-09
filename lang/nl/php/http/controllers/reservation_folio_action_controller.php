<?php

// I18N-01 — nl translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Betaallink staat klaar — kopieer hem hieronder en stuur hem naar de gast. De betaling verschijnt hier zodra Stripe die bevestigt.',
    'card_link_nothing_due' => 'Op deze reservering staat niets open, dus er valt geen betaallink voor te maken.',
    'card_link_over_balance' => 'Een betaallink kan hoogstens gelden voor wat nog openstaat: :amount.',
    'card_link_no_stripe' => 'Voor kaartbetalingen moet het Stripe-account van deze organisatie zijn ingericht en goedgekeurd (Facturatie → kaartbetalingen). Registreer intussen contant geld of een bankoverschrijving.',
    'card_link_failed' => 'We konden de betaallink nu niet maken — probeer het over een minuut opnieuw.',
    'card_link_processing' => 'Er wordt al een kaartbetaling voor deze reservering verwerkt. Het resultaat verschijnt hier binnenkort.',
    'card_link_emailed' => 'Hij is ook naar de gast gemaild.',
    'card_link_email_full_only' => 'Niet gemaild: de e-mail vermeldt het volledige openstaande bedrag, dus die gaat alleen mee met een link voor het volledige bedrag.',
    'card_link_email_no_address' => 'Niet gemaild: van de gast is geen e-mailadres bekend.',
    'card_link_email_turned_off' => 'Niet gemaild: betalingsmails zijn uitgezet voor deze accommodatie of door de gast.',
    'card_link_email_mail_off' => 'Niet gemaild: e-mail staat op deze server voorlopig uit — stuur de link zelf.',
    'payment_amount_invalid' => 'Voer een betalingsbedrag groter dan nul in.',
    'payment_recorded' => 'Betaling geregistreerd.',
    'charge_amount_invalid' => 'Voer een bedrag voor de post groter dan nul in.',
    'charge_added' => 'Post toegevoegd.',
    'refund_only_settled' => 'Alleen een voldane betaling kan worden terugbetaald.',
    'already_fully_refunded' => 'Deze betaling is al volledig terugbetaald.',
    'refund_amount_invalid' => 'Voer een terugbetalingsbedrag groter dan nul in.',
    'refund_exceeds' => 'Deze terugbetaling is geweigerd — op die betaling kan nog maar :amount :currency worden terugbetaald.',
    'refund_issued' => 'Terugbetaling uitgevoerd.',
    'billed_to_account' => 'Op rekening gezet bij :account. Het saldo blijft openstaan tot er is betaald.',
    'returned_to_guest' => 'Teruggezet naar de folio van de gast.',
    'hold_released' => 'Pre-autorisatie vrijgegeven — de kaart van de gast is weer vrij en er is niets afgeschreven.',
];
