<?php

// I18N-01 — fr translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Cette organisation est actuellement en lecture seule, rien n’a donc été modifié.',
    'not_set_up' => 'Les connexions aux canaux ne sont pas encore activées, rien n’a donc été envoyé.',
    'not_connected' => 'Cet établissement n’est pas encore connecté à Channex.',
    'channex_refused' => 'Channex a refusé la demande. Rien n’a été modifié ici ; veuillez réessayer dans une minute.',
    'channex_unreachable' => 'Channex est injoignable. Rien n’a été modifié ici ; veuillez réessayer dans une minute.',
    'connect_started' => 'Connexion de l’établissement :property à Channex en cours. Cela prend une ou deux minutes ; la page indique quand c’est terminé.',
    'sync_started' => 'Envoi complet vers Channex en cours : disponibilités, tarifs et restrictions des 500 prochains jours.',
    'sync_once_a_day' => 'Tout a déjà été envoyé au cours des dernières 24 heures. Channex autorise un envoi complet par jour ; les modifications continuent d’être envoyées automatiquement.',
    'refreshed' => 'La liste des canaux a été relue depuis Channex.',
    'unknown_ota' => 'Ce canal ne figure pas dans la liste de cet établissement. Relisez la liste et réessayez.',
    'ota_on' => 'Le canal est activé. Il reçoit désormais les disponibilités et les tarifs, et envoie ses réservations ici.',
    'ota_off' => 'Le canal est désactivé. Il ne reçoit plus les disponibilités ni les tarifs.',
    'disconnected' => 'Déconnecté. Plus rien n’est envoyé à Channex pour cet établissement ; les réservations que Channex envoie encore continuent d’être reçues.',
    'retry_started' => 'Nouvelle tentative d’import de cette réservation.',
    'nothing_to_retry' => 'Rien à relancer : la réservation est déjà importée, ou une nouvelle tentative automatique est encore en cours.',
];
