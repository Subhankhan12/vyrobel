<?php

// I18N-01 — pt translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Organização em pausa — os convites estão, por agora, em modo só de leitura.',
    'password_required' => 'Introduza a sua palavra-passe para enviar o convite.',
    'password_wrong' => 'Essa palavra-passe não está correta — introduza a que usa para iniciar sessão.',
    'name_required' => 'Introduza o nome da pessoa ou da empresa.',
    'email_required' => 'Introduza o endereço de e-mail para onde vai o convite.',
    'email_invalid' => 'Isso não parece um endereço de e-mail.',
    'commission_range' => 'A comissão tem de ser um número entre 0 e 100.',
    'unit_owned_by' => ':unit (proprietário: :owner)',
    'another_owner' => 'outro proprietário',
    'units_already_owned' => '{1} :units já tem proprietário. O proprietário de uma unidade decide quem recebe por ela, por isso um convite só pode atribuir unidades sem proprietário.|[0,*] :units já têm proprietário. O proprietário de uma unidade decide quem recebe por ela, por isso um convite só pode atribuir unidades sem proprietário.',
    'email_cannot_be_invited' => 'Não é possível convidar esse e-mail — pode já ter uma conta Vyrobel.',
    'invite_sent' => 'Convite enviado para :email.',
    'invite_saved_no_mail' => 'Convite guardado para :email. A Vyrobel ainda não está a enviar e-mails, por isso a pessoa ainda não foi informada.',
    'invite_saved_undeliverable' => 'Convite guardado para :email, mas esse endereço não pode receber e-mails, por isso não foi enviado nada. Verifique o endereço, cancele este convite e envie um novo convite para o endereço correto.',
    'invite_saved_mail_failed' => 'Convite guardado para :email, mas não foi possível enviar o e-mail neste momento, por isso a pessoa ainda não foi informada. Use «Reenviar» dentro de alguns minutos.',
];
