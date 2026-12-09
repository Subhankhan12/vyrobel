<?php

// I18N-01 — fr translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Lien de paiement prêt — copiez-le ci-dessous et envoyez-le au client. Le paiement apparaîtra ici dès que Stripe l’aura confirmé.',
    'card_link_nothing_due' => 'Rien n’est dû sur cette réservation, il n’y a donc pas de lien de paiement à créer.',
    'card_link_over_balance' => 'Un lien de paiement ne peut pas dépasser le montant restant dû : :amount.',
    'card_link_no_stripe' => 'Les paiements par carte nécessitent que le compte Stripe de cette organisation soit configuré et approuvé (Facturation → Acceptation des cartes). En attendant, enregistrez un paiement en espèces ou par virement bancaire.',
    'card_link_failed' => 'Impossible de créer le lien de paiement pour le moment — veuillez réessayer dans une minute.',
    'card_link_processing' => 'Un paiement par carte pour cette réservation est déjà en cours de traitement. Son résultat s’affichera ici sous peu.',
    'card_link_emailed' => 'Il a aussi été envoyé au client par e-mail.',
    'card_link_email_full_only' => 'Il n’a pas été envoyé par e-mail : l’e-mail indique le solde total, il n’accompagne donc qu’un lien portant sur le solde total.',
    'card_link_email_no_address' => 'Il n’a pas été envoyé par e-mail : le client n’a aucune adresse e-mail enregistrée.',
    'card_link_email_turned_off' => 'Il n’a pas été envoyé par e-mail : les e-mails de paiement sont désactivés pour cet établissement ou par le client.',
    'card_link_email_mail_off' => 'Il n’a pas été envoyé par e-mail : l’envoi d’e-mails est désactivé sur ce serveur pour l’instant — envoyez le lien vous-même.',
    'payment_amount_invalid' => 'Saisissez un montant de paiement supérieur à zéro.',
    'payment_recorded' => 'Paiement enregistré.',
    'charge_amount_invalid' => 'Saisissez un montant de prestation supérieur à zéro.',
    'charge_added' => 'Prestation ajoutée.',
    'refund_only_settled' => 'Seul un paiement encaissé peut être remboursé.',
    'already_fully_refunded' => 'Ce paiement est déjà entièrement remboursé.',
    'refund_amount_invalid' => 'Saisissez un montant de remboursement supérieur à zéro.',
    'refund_exceeds' => 'Remboursement refusé — seuls :amount :currency peuvent encore être remboursés sur ce paiement.',
    'refund_issued' => 'Remboursement effectué.',
    'billed_to_account' => 'Facturé à :account. Le solde reste dû jusqu’à son règlement.',
    'returned_to_guest' => 'Renvoyé sur le folio du client.',
    'hold_released' => 'Empreinte libérée — la carte du client a été libérée et rien n’a été débité.',
];
