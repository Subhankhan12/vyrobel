<?php

// I18N-01 — ru translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => 'Не подтверждена 7+ дней',
    'bucket_unverified_definition' => 'Создана более 7 дней назад, и ни один из её пользователей не подтвердил адрес эл. почты.',
    'bucket_never_signed_in' => 'Ни разу не входили',
    'bucket_never_signed_in_definition' => 'Ни один из её пользователей ни разу не завершил вход. ⚠️ Сеанс регистрации сам по себе не считается входом, так что это значит «не вернулись после регистрации».',
    'bucket_via_x' => 'Создана через X',
    'bucket_via_x_definition' => 'Регистрация через X. X не подтверждает адрес эл. почты так, как Google, — это принятый риск захвата чужого адреса. Показывается для проверки, автоматически никаких действий не выполняется.',
    'bucket_abandoned' => 'Заброшенные регистрации (30+ дней)',
    'bucket_abandoned_definition' => 'Создана более 30 дней назад, никто не подтвердил адрес эл. почты и никто ни разу не входил. Откройте организацию, чтобы заблокировать её, затем удалите её, введя свой пароль. Автоматически ничего не удаляется.',
    'bucket_abandoned_definition_auto' => 'Создана более 30 дней назад, никто не подтвердил адрес эл. почты и никто ни разу не входил. Автоматическая очистка ВКЛЮЧЕНА: каждая получает предупреждение по эл. почте и удаляется через 14 дней, если никто не войдёт. Внутренние, заблокированные и защищённые организации не затрагиваются никогда.',
    'status_active' => 'Активен',
    'status_trialing' => 'Пробный период',
    'status_suspended' => 'Заблокирован',
    'status_cancelled' => 'Отменён',
    'status_archived' => 'В архиве',
    'subscription_trialing' => 'Пробный период',
    'subscription_active' => 'Активна — оплачивается',
    'subscription_past_due' => 'Просрочена',
    'subscription_canceled' => 'Отменена',
    'subscription_incomplete' => 'Не завершена',
    'subscription_paused' => 'Приостановлена',
    'plan_on_free_trial' => ':plan · пробный период',
    'plan_complimentary' => ':plan · комплиментарный',
];
