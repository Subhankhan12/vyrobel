<?php

// I18N-01 — it translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'Il pagamento del Suo abbonamento non è riuscito',
    'preheader' => 'Paghi la fattura in sospeso entro la data :date per mantenere l’accesso completo.',
    'heading' => 'Il pagamento del Suo abbonamento non è riuscito',
    'body' => 'Non è stato possibile incassare il pagamento dell’abbonamento per :organization. Tutto continua a funzionare fino alla data :date e nel frattempo Stripe riproverà ad addebitare la carta. Può anche pagare direttamente la fattura in sospeso da Fatturazione, con la stessa carta o con una nuova.',
    'after' => 'Se entro quella data il pagamento non è andato a buon fine, l’organizzazione passa in sola lettura: potrà ancora visualizzare tutto ed effettuare il check-out degli ospiti in casa, ma le nuove prenotazioni, le modifiche e il sito di prenotazione restano fermi fino al pagamento.',
    'cta' => 'Paga la fattura',
    'why' => 'Riceve questa e-mail perché può gestire la fatturazione di questa organizzazione.',
];
