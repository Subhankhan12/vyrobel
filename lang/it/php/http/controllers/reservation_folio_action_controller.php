<?php

// I18N-01 — it translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Link di pagamento pronto — copiarlo qui sotto e inviarlo all’ospite. Il pagamento compare qui non appena Stripe lo conferma.',
    'card_link_nothing_due' => 'Su questa prenotazione non c’è nulla da pagare, quindi non c’è nulla per cui creare un link di pagamento.',
    'card_link_over_balance' => 'Un link di pagamento può essere al massimo pari a quanto resta da pagare: :amount.',
    'card_link_no_stripe' => 'I pagamenti con carta richiedono che l’account Stripe di questa organizzazione sia configurato e approvato (Fatturazione → pagamenti con carta). Nel frattempo, registrare contanti o un bonifico.',
    'card_link_failed' => 'Non è stato possibile creare il link di pagamento — riprovare tra un minuto.',
    'card_link_processing' => 'Un pagamento con carta per questa prenotazione è già in elaborazione. L’esito comparirà qui a breve.',
    'card_link_emailed' => 'È stato inviato anche all’ospite via e-mail.',
    'card_link_email_full_only' => 'Non inviato via e-mail: l’e-mail indica l’intero saldo, quindi viene inviata solo con un link per l’intero saldo.',
    'card_link_email_no_address' => 'Non inviato via e-mail: l’ospite non ha un indirizzo e-mail registrato.',
    'card_link_email_turned_off' => 'Non inviato via e-mail: le e-mail di pagamento sono disattivate per questa struttura o dall’ospite.',
    'card_link_email_mail_off' => 'Non inviato via e-mail: per il momento l’e-mail è disattivata su questo server — inviare il link manualmente.',
    'payment_amount_invalid' => 'Inserire un importo di pagamento maggiore di zero.',
    'payment_recorded' => 'Pagamento registrato.',
    'charge_amount_invalid' => 'Inserire un importo di addebito maggiore di zero.',
    'charge_added' => 'Addebito aggiunto.',
    'refund_only_settled' => 'Si può rimborsare solo un pagamento completato.',
    'already_fully_refunded' => 'Questo pagamento è già stato rimborsato per intero.',
    'refund_amount_invalid' => 'Inserire un importo di rimborso maggiore di zero.',
    'refund_exceeds' => 'Rimborso rifiutato — su questo pagamento sono ancora rimborsabili solo :amount :currency.',
    'refund_issued' => 'Rimborso emesso.',
    'billed_to_account' => 'Addebitato a :account. Il saldo resta dovuto finché l’azienda non paga.',
    'returned_to_guest' => 'Riportato sul conto dell’ospite.',
    'hold_released' => 'Preautorizzazione sbloccata — la carta dell’ospite è stata liberata e non è stato addebitato nulla.',
];
