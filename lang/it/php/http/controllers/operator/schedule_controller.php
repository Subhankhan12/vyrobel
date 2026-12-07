<?php

// I18N-01 — it translation of lang/en/php/http/controllers/operator/schedule_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'shift_updated' => 'Turno aggiornato.',
    'shift_moved' => 'Turno spostato.',
    'bulk_added' => '{1} :count turno aggiunto.|[0,*] :count turni aggiunti.',
    'bulk_changed' => '{1} :count turno esistente modificato.|[0,*] :count turni esistenti modificati.',
    'bulk_unchanged' => '{1} :count turno era già impostato così.|[0,*] :count turni erano già impostati così.',
    'bulk_cleared' => '{1} :count turno rimosso.|[0,*] :count turni rimossi.',
    'bulk_nothing_to_clear' => 'In quei giorni non c’erano turni da rimuovere.',
    'bulk_refused' => '{1} Non è stato salvato nulla perché :count turno cadrebbe in un’assenza approvata:|[0,*] Non è stato salvato nulla perché :count turni cadrebbero in un’assenza approvata:',
    'bulk_conflict_line' => ':name ha un’assenza approvata in data :date.',
    'bulk_conflicts_more' => '{1} …e :count altro.|[0,*] …e altri :count.',
    'bulk_days_too_many' => '{1} Un salvataggio può coprire al massimo :max giorno: scegliere meno giorni.|[0,*] Un salvataggio può coprire al massimo :max giorni: scegliere meno giorni.',
    'bulk_too_large' => '{1} Un salvataggio può contenere al massimo :max turno: scegliere meno persone o giorni.|[0,*] Un salvataggio può contenere al massimo :max turni: scegliere meno persone o giorni.',
    'bulk_not_on_roster' => 'Una delle persone scelte non è nella pianificazione turni di questo team: scegliere di nuovo i membri del team.',
    'bulk_choose_both' => 'Scegliere almeno un membro del team e un giorno.',
    'time_off_requested' => 'Richiesta di assenza inviata.',
    'leave_added' => 'Assenza aggiunta.',
    'time_off_approved' => 'Assenza approvata.',
    'time_off_declined' => 'Assenza rifiutata.',
    'week_published' => 'Settimana pubblicata: il team è stato avvisato.',
    'open_shift_added' => 'Turno scoperto aggiunto.',
    'open_shift_assigned' => 'Turno scoperto assegnato.',
    'open_shift_removed' => 'Turno scoperto rimosso.',
    'pdf_leave_kind' => 'Assenza',
    'pdf_status_approved' => 'Approvata',
    'pdf_status_pending' => 'In attesa',
    'read_only' => 'La Sua organizzazione è in sola lettura: la pianificazione turni è sospesa.',
];
