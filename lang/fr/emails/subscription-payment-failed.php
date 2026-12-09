<?php

// I18N-01 — fr translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'Le paiement de votre abonnement a échoué',
    'preheader' => 'Payez la facture en attente avant le :date pour conserver un accès complet.',
    'heading' => 'Le paiement de votre abonnement a échoué',
    'body' => 'Nous n’avons pas pu encaisser le paiement de l’abonnement pour :organization. Tout continue de fonctionner jusqu’au :date, et Stripe retentera le débit de la carte d’ici là. Vous pouvez aussi payer vous-même la facture en attente depuis la page « Facturation », avec la même carte ou une nouvelle.',
    'after' => 'Si le paiement n’est pas passé d’ici là, l’organisation passe en lecture seule : vous pourrez toujours tout consulter et faire le check-out des clients en séjour, mais les nouvelles réservations, les modifications et la page de réservation seront suspendues jusqu’au paiement.',
    'cta' => 'Payer la facture',
    'why' => 'Vous recevez cet e-mail car vous pouvez gérer la facturation de cette organisation.',
];
