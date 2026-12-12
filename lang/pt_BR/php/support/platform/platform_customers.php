<?php

// I18N-01 — pt_BR translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => 'Sem verificação há mais de 7 dias',
    'bucket_unverified_definition' => 'Criada há mais de 7 dias, e nenhum dos usuários confirmou um endereço de e-mail.',
    'bucket_never_signed_in' => 'Nunca fez login',
    'bucket_never_signed_in_definition' => 'Nenhum dos usuários concluiu um login. ⚠️ A sessão do próprio cadastro não é um login, então isto significa “nunca voltou depois de se cadastrar”.',
    'bucket_via_x' => 'Criada com X',
    'bucket_via_x_definition' => 'Cadastro feito pelo X. O X não comprova um endereço de e-mail como o Google faz — o risco aceito de apropriação indevida. Exibida para revisão, nunca tratada automaticamente.',
    'bucket_abandoned' => 'Cadastros abandonados (mais de 30 dias)',
    'bucket_abandoned_definition' => 'Criada há mais de 30 dias, ninguém confirmou um endereço de e-mail e ninguém nunca fez login. Abra uma organização para suspendê-la e, depois, exclua-a com sua senha. Nunca se remove nada automaticamente.',
    'bucket_abandoned_definition_auto' => 'Criada há mais de 30 dias, ninguém confirmou um endereço de e-mail e ninguém nunca fez login. A limpeza automática está ATIVADA: cada uma recebe um aviso por e-mail e é excluída 14 dias depois se ninguém fizer login. Organizações internas, bloqueadas e protegidas nunca são tocadas.',
    'status_active' => 'Ativa',
    'status_trialing' => 'Em período de teste gratuito',
    'status_suspended' => 'Suspensa',
    'status_cancelled' => 'Cancelada',
    'status_archived' => 'Arquivada',
    'subscription_trialing' => 'Em período de teste gratuito',
    'subscription_active' => 'Ativa — faturada',
    'subscription_past_due' => 'Em atraso',
    'subscription_canceled' => 'Cancelada',
    'subscription_incomplete' => 'Incompleta',
    'subscription_paused' => 'Em pausa',
    'plan_on_free_trial' => ':plan · período de teste gratuito',
    'plan_complimentary' => ':plan · de cortesia',
];
