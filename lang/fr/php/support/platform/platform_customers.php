<?php

// I18N-01 — fr translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => 'Non vérifiée depuis 7 jours ou plus',
    'bucket_unverified_definition' => 'Créée il y a plus de 7 jours, et aucun de ses utilisateurs n’a confirmé d’adresse e-mail.',
    'bucket_never_signed_in' => 'Aucune connexion',
    'bucket_never_signed_in_definition' => 'Aucun de ses utilisateurs n’a jamais finalisé de connexion. ⚠️ La session d’inscription elle-même n’est pas une connexion : cela signifie donc « jamais revenu après l’inscription ».',
    'bucket_via_x' => 'Créée avec X',
    'bucket_via_x_definition' => 'Inscription via X. X ne vérifie pas l’adresse e-mail comme le fait Google — c’est le risque d’usurpation accepté. Signalée pour examen, jamais traitée automatiquement.',
    'bucket_abandoned' => 'Inscriptions abandonnées (30 jours ou plus)',
    'bucket_abandoned_definition' => 'Créée il y a plus de 30 jours, personne n’a confirmé d’adresse e-mail et personne ne s’est jamais connecté. Ouvrez-en une pour la suspendre, puis supprimez-la avec votre mot de passe. Rien n’est jamais supprimé automatiquement.',
    'bucket_abandoned_definition_auto' => 'Créée il y a plus de 30 jours, personne n’a confirmé d’adresse e-mail et personne ne s’est jamais connecté. Le nettoyage automatique est ACTIVÉ : chacune reçoit un avertissement par e-mail, puis est supprimée 14 jours plus tard si personne ne se connecte. Les organisations internes, verrouillées et protégées ne sont jamais touchées.',
    'status_active' => 'Active',
    'status_trialing' => 'En essai gratuit',
    'status_suspended' => 'Suspendue',
    'status_cancelled' => 'Résiliée',
    'status_archived' => 'Archivée',
    'subscription_trialing' => 'En essai gratuit',
    'subscription_active' => 'Actif — facturé',
    'subscription_past_due' => 'Paiement en retard',
    'subscription_canceled' => 'Résilié',
    'subscription_incomplete' => 'Incomplet',
    'subscription_paused' => 'En pause',
    'plan_on_free_trial' => ':plan · essai gratuit',
    'plan_complimentary' => ':plan · offerte',
];
