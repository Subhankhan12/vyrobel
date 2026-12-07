<?php

// I18N-01 — pt translation of lang/en/php/http/controllers/operator/schedule_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'shift_updated' => 'Turno atualizado.',
    'shift_moved' => 'Turno movido.',
    'bulk_added' => '{1} :count turno adicionado.|[0,*] :count turnos adicionados.',
    'bulk_changed' => '{1} :count turno existente alterado.|[0,*] :count turnos existentes alterados.',
    'bulk_unchanged' => '{1} :count turno já estava definido assim.|[0,*] :count turnos já estavam definidos assim.',
    'bulk_cleared' => '{1} :count turno removido.|[0,*] :count turnos removidos.',
    'bulk_nothing_to_clear' => 'Não havia turnos para remover nesses dias.',
    'bulk_refused' => '{1} Nada foi guardado — :count turno coincidiria com uma ausência aprovada:|[0,*] Nada foi guardado — :count turnos coincidiriam com ausências aprovadas:',
    'bulk_conflict_line' => ':name tem uma ausência aprovada no dia :date.',
    'bulk_conflicts_more' => '{1} …e mais :count.|[0,*] …e mais :count.',
    'bulk_days_too_many' => '{1} Só pode guardar :max dia de cada vez — selecione menos dias.|[0,*] Só pode guardar até :max dias de cada vez — selecione menos dias.',
    'bulk_too_large' => '{1} Só pode guardar :max turno de cada vez — selecione menos pessoas ou dias.|[0,*] Só pode guardar até :max turnos de cada vez — selecione menos pessoas ou dias.',
    'bulk_not_on_roster' => 'Uma das pessoas que selecionou não está na escala desta equipa — selecione novamente os membros da equipa.',
    'bulk_choose_both' => 'Selecione pelo menos um membro da equipa e um dia.',
    'time_off_requested' => 'Pedido de ausência enviado.',
    'leave_added' => 'Ausência adicionada.',
    'time_off_approved' => 'Ausência aprovada.',
    'time_off_declined' => 'Ausência recusada.',
    'week_published' => 'Semana publicada — a equipa foi notificada.',
    'open_shift_added' => 'Turno em aberto adicionado.',
    'open_shift_assigned' => 'Turno em aberto atribuído.',
    'open_shift_removed' => 'Turno em aberto removido.',
    'pdf_leave_kind' => 'Ausência',
    'pdf_status_approved' => 'Aprovada',
    'pdf_status_pending' => 'Pendente',
    'read_only' => 'A sua organização está em modo só de leitura neste momento — a escala está em pausa.',
];
