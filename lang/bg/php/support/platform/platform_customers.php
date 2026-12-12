<?php

// I18N-01 — bg translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => 'Непотвърдени повече от 7 дни',
    'bucket_unverified_definition' => 'Създадена преди повече от 7 дни и никой от потребителите ѝ не е потвърдил имейл адрес.',
    'bucket_never_signed_in' => 'Без нито един вход',
    'bucket_never_signed_in_definition' => 'Нито един от потребителите ѝ не е завършвал вход. ⚠️ Сесията при регистрация сама по себе си не е вход, затова това означава „не се е върнал след регистрацията“.',
    'bucket_via_x' => 'Регистрация чрез X',
    'bucket_via_x_definition' => 'Регистрирана чрез платформата X. Платформата X не доказва имейл адреса така, както го прави Google – приет риск от заемане на чужд адрес. Показва се за преглед и никога не се обработва автоматично.',
    'bucket_abandoned' => 'Изоставени регистрации (30+ дни)',
    'bucket_abandoned_definition' => 'Създадена преди повече от 30 дни, никой не е потвърдил имейл адрес и никой никога не е влизал. Отворете организацията, за да я блокирате, после я изтрийте с паролата си. Нищо не се премахва автоматично.',
    'bucket_abandoned_definition_auto' => 'Създадена преди повече от 30 дни, никой не е потвърдил имейл адрес и никой никога не е влизал. Автоматичното почистване е ВКЛЮЧЕНО: всяка получава предупреждение по имейл и се изтрива 14 дни по-късно, ако никой не влезе. Вътрешните, заключените и защитените организации никога не се засягат.',
    'status_active' => 'Активна',
    'status_trialing' => 'В безплатен пробен период',
    'status_suspended' => 'Блокирана',
    'status_cancelled' => 'Прекратена',
    'status_archived' => 'Архивирана',
    'subscription_trialing' => 'В безплатен пробен период',
    'subscription_active' => 'Активен – фактурира се',
    'subscription_past_due' => 'Просрочено плащане',
    'subscription_canceled' => 'Прекратен',
    'subscription_incomplete' => 'Незавършен',
    'subscription_paused' => 'На пауза',
    'plan_on_free_trial' => ':plan · безплатен пробен период',
    'plan_complimentary' => ':plan · комплиментарен',
];
