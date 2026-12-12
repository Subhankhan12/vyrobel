<?php

// I18N-01 — es translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => 'Sin verificar desde hace 7 días o más',
    'bucket_unverified_definition' => 'Se creó hace más de 7 días y ninguno de sus usuarios ha confirmado una dirección de correo electrónico.',
    'bucket_never_signed_in' => 'Nunca inició sesión',
    'bucket_never_signed_in_definition' => 'Ninguno de sus usuarios ha completado nunca un inicio de sesión. ⚠️ La sesión del propio registro no cuenta como inicio de sesión, así que esto significa “nunca volvió después de registrarse”.',
    'bucket_via_x' => 'Creada con X',
    'bucket_via_x_definition' => 'Se registró a través de X. X no verifica una dirección de correo electrónico como lo hace Google: es el riesgo de suplantación aceptado. Se muestra para revisión; nunca se actúa de forma automática.',
    'bucket_abandoned' => 'Registros abandonados (30 días o más)',
    'bucket_abandoned_definition' => 'Se creó hace más de 30 días, nadie ha confirmado una dirección de correo electrónico y nadie ha iniciado sesión nunca. Abra una organización para suspenderla y, después, elimínela con su contraseña. Nunca se elimina nada de forma automática.',
    'bucket_abandoned_definition_auto' => 'Se creó hace más de 30 días, nadie ha confirmado una dirección de correo electrónico y nadie ha iniciado sesión nunca. La limpieza automática está ACTIVADA: cada una recibe un aviso por correo y se elimina 14 días después si nadie inicia sesión. Las organizaciones internas, bloqueadas y protegidas nunca se tocan.',
    'status_active' => 'Activa',
    'status_trialing' => 'En prueba gratuita',
    'status_suspended' => 'Suspendida',
    'status_cancelled' => 'Cancelada',
    'status_archived' => 'Archivada',
    'subscription_trialing' => 'En prueba gratuita',
    'subscription_active' => 'Activa: facturada',
    'subscription_past_due' => 'Con pago vencido',
    'subscription_canceled' => 'Cancelada',
    'subscription_incomplete' => 'Incompleta',
    'subscription_paused' => 'En pausa',
    'plan_on_free_trial' => ':plan · prueba gratuita',
    'plan_complimentary' => ':plan · de cortesía',
];
