<?php

// I18N-01 — pt translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => 'Por confirmar há mais de 7 dias',
    'bucket_unverified_definition' => 'Criada há mais de 7 dias, e nenhum dos seus utilizadores confirmou um endereço de e-mail.',
    'bucket_never_signed_in' => 'Nunca iniciou sessão',
    'bucket_never_signed_in_definition' => 'Nenhum dos seus utilizadores concluiu alguma vez um início de sessão. ⚠️ A sessão de registo não conta como início de sessão, por isso isto significa «nunca voltou depois do registo».',
    'bucket_via_x' => 'Criada com X',
    'bucket_via_x_definition' => 'Registo feito através do X. O X não comprova um endereço de e-mail da forma como a Google o faz — o risco de usurpação aceite. Apresentado para revisão, nunca tratado automaticamente.',
    'bucket_abandoned' => 'Registos abandonados (mais de 30 dias)',
    'bucket_abandoned_definition' => 'Criada há mais de 30 dias, ninguém confirmou um endereço de e-mail e ninguém iniciou sessão alguma vez. Abra uma organização para a suspender e, depois, elimine-a com a sua palavra-passe. Nunca é removido nada automaticamente.',
    'bucket_abandoned_definition_auto' => 'Criada há mais de 30 dias, ninguém confirmou um endereço de e-mail e ninguém iniciou sessão alguma vez. A limpeza automática está LIGADA: cada uma recebe um aviso por e-mail e é eliminada 14 dias depois se ninguém iniciar sessão. As organizações internas, bloqueadas e protegidas nunca são tocadas.',
    'status_active' => 'Ativa',
    'status_trialing' => 'Em período de teste',
    'status_suspended' => 'Suspensa',
    'status_cancelled' => 'Cancelada',
    'status_archived' => 'Arquivada',
    'subscription_trialing' => 'Em período de teste',
    'subscription_active' => 'Ativa — faturada',
    'subscription_past_due' => 'Em atraso',
    'subscription_canceled' => 'Cancelada',
    'subscription_incomplete' => 'Incompleta',
    'subscription_paused' => 'Em pausa',
    'plan_on_free_trial' => ':plan · período de teste',
    'plan_complimentary' => ':plan · de cortesia',
];
