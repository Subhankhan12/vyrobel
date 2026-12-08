<?php

// I18N-01 — pt_BR translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'Organização em pausa — os convites ficam em modo somente leitura por enquanto.',
    'password_required' => 'Informe sua senha para enviar o convite.',
    'password_wrong' => 'Senha incorreta — informe a senha que você usa para entrar.',
    'name_required' => 'Informe o nome da pessoa ou da empresa.',
    'email_required' => 'Informe o e-mail para o qual o convite será enviado.',
    'email_invalid' => 'Isso não parece um endereço de e-mail.',
    'commission_range' => 'A comissão deve ser um número entre 0 e 100.',
    'unit_owned_by' => ':unit (proprietário: :owner)',
    'another_owner' => 'outro proprietário',
    'units_already_owned' => '{1} :units já tem proprietário. O proprietário de uma unidade define quem recebe por ela, por isso um convite só pode incluir unidades sem proprietário.|[0,*] :units já têm proprietários. O proprietário de uma unidade define quem recebe por ela, por isso um convite só pode incluir unidades sem proprietário.',
    'email_cannot_be_invited' => 'Não é possível convidar este e-mail — talvez ele já tenha uma conta Vyrobel.',
    'invite_sent' => 'Convite enviado para :email.',
    'invite_saved_no_mail' => 'Convite salvo para :email. A Vyrobel ainda não está enviando e-mails, então a pessoa ainda não foi avisada.',
    'invite_saved_undeliverable' => 'Convite salvo para :email, mas esse endereço não pode receber e-mails, então nada foi enviado. Confira o endereço, cancele este convite e envie um novo convite para o endereço certo.',
    'invite_saved_mail_failed' => 'Convite salvo para :email, mas não foi possível enviar o e-mail agora, então a pessoa ainda não foi avisada. Use “Reenviar” daqui a alguns minutos.',
];
