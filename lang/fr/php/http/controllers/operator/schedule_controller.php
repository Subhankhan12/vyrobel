<?php

// I18N-01 — fr translation of lang/en/php/http/controllers/operator/schedule_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'shift_updated' => 'Horaire mis à jour.',
    'shift_moved' => 'Horaire déplacé.',
    'bulk_added' => '{1} :count horaire ajouté.|[0,*] :count horaires ajoutés.',
    'bulk_changed' => '{1} :count horaire existant modifié.|[0,*] :count horaires existants modifiés.',
    'bulk_unchanged' => '{1} :count horaire était déjà défini ainsi.|[0,*] :count horaires étaient déjà définis ainsi.',
    'bulk_cleared' => '{1} :count horaire supprimé.|[0,*] :count horaires supprimés.',
    'bulk_nothing_to_clear' => 'Il n’y avait aucun horaire à supprimer ces jours-là.',
    'bulk_refused' => '{1} Rien n’a été enregistré — :count horaire tomberait sur un congé approuvé :|[0,*] Rien n’a été enregistré — :count horaires tomberaient sur un congé approuvé :',
    'bulk_conflict_line' => ':name est en congé approuvé : :date.',
    'bulk_conflicts_more' => '{1} …et :count autre.|[0,*] …et :count autres.',
    'bulk_days_too_many' => '{1} Un enregistrement peut couvrir au maximum :max jour — choisissez moins de jours.|[0,*] Un enregistrement peut couvrir au maximum :max jours — choisissez moins de jours.',
    'bulk_too_large' => '{1} Un enregistrement peut contenir au maximum :max horaire — choisissez moins de personnes ou de jours.|[0,*] Un enregistrement peut contenir au maximum :max horaires — choisissez moins de personnes ou de jours.',
    'bulk_not_on_roster' => 'Une personne choisie ne figure pas au planning de cette équipe — choisissez de nouveau les membres de l’équipe.',
    'bulk_choose_both' => 'Choisissez au moins un membre de l’équipe et un jour.',
    'time_off_requested' => 'Demande de congé envoyée.',
    'leave_added' => 'Congé ajouté.',
    'time_off_approved' => 'Congé approuvé.',
    'time_off_declined' => 'Congé refusé.',
    'week_published' => 'Semaine publiée — l’équipe a été prévenue.',
    'open_shift_added' => 'Horaire à pourvoir ajouté.',
    'open_shift_assigned' => 'Horaire à pourvoir attribué.',
    'open_shift_removed' => 'Horaire à pourvoir supprimé.',
    'pdf_leave_kind' => 'Congé',
    'pdf_status_approved' => 'Approuvé',
    'pdf_status_pending' => 'En attente',
    'read_only' => 'Votre organisation est en lecture seule pour le moment — le planning d’équipe est suspendu.',
];
