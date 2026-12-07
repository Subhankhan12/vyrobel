<?php

// I18N-01 — es translation of lang/en/php/http/controllers/operator/schedule_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'shift_updated' => 'Se actualizó el turno.',
    'shift_moved' => 'Se movió el turno.',
    'bulk_added' => '{1} Se agregó :count turno.|[0,*] Se agregaron :count turnos.',
    'bulk_changed' => '{1} Se cambió :count turno existente.|[0,*] Se cambiaron :count turnos existentes.',
    'bulk_unchanged' => '{1} :count turno ya estaba fijado así.|[0,*] :count turnos ya estaban fijados así.',
    'bulk_cleared' => '{1} Se quitó :count turno.|[0,*] Se quitaron :count turnos.',
    'bulk_nothing_to_clear' => 'No había turnos que quitar en esos días.',
    'bulk_refused' => '{1} No se guardó nada porque :count turno caería en un permiso aprobado:|[0,*] No se guardó nada porque :count turnos caerían en un permiso aprobado:',
    'bulk_conflict_line' => ':name está de permiso aprobado el :date.',
    'bulk_conflicts_more' => '{1} …y :count más.|[0,*] …y :count más.',
    'bulk_days_too_many' => '{1} De una vez se puede guardar como máximo :max día: elija menos días.|[0,*] De una vez se pueden guardar como máximo :max días: elija menos días.',
    'bulk_too_large' => '{1} De una vez se puede guardar como máximo :max turno: elija menos personas o días.|[0,*] De una vez se pueden guardar como máximo :max turnos: elija menos personas o días.',
    'bulk_not_on_roster' => 'Una de las personas elegidas no está en la planificación de este equipo: vuelva a elegir a los miembros del equipo.',
    'bulk_choose_both' => 'Elija al menos un miembro del equipo y un día.',
    'time_off_requested' => 'Se envió la solicitud de permiso.',
    'leave_added' => 'Se agregó el permiso.',
    'time_off_approved' => 'Permiso aprobado.',
    'time_off_declined' => 'Permiso rechazado.',
    'week_published' => 'Semana publicada: se avisó al equipo.',
    'open_shift_added' => 'Se agregó el turno abierto.',
    'open_shift_assigned' => 'Se asignó el turno abierto.',
    'open_shift_removed' => 'Se quitó el turno abierto.',
    'pdf_leave_kind' => 'Permiso',
    'pdf_status_approved' => 'Aprobado',
    'pdf_status_pending' => 'Pendiente',
    'read_only' => 'Su organización está en modo de solo lectura en este momento: la planificación de turnos está en pausa.',
];
