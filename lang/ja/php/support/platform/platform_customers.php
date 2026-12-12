<?php

// I18N-01 — ja translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => '7日以上未確認',
    'bucket_unverified_definition' => '作成から7日以上が経過し、どのユーザーもメールアドレスを確認していません。',
    'bucket_never_signed_in' => '一度もログインなし',
    'bucket_never_signed_in_definition' => 'どのユーザーもログインを完了したことがありません。⚠️ 新規登録時のセッション自体はログインに含まれないため、これは「登録後に一度も戻ってきていない」という意味です。',
    'bucket_via_x' => 'Xで作成',
    'bucket_via_x_definition' => 'Xで登録しています。XはGoogleのようにメールアドレスを証明しません。許容済みのなりすまし登録のリスクです。確認のために表示しているだけで、自動で対応することはありません。',
    'bucket_abandoned' => '放置された登録（30日以上）',
    'bucket_abandoned_definition' => '作成から30日以上が経過し、誰もメールアドレスを確認しておらず、一度もログインしていません。ワークスペースを開いて利用停止にし、そのあとパスワードを入力して削除してください。自動的に削除されることは一切ありません。',
    'bucket_abandoned_definition_auto' => '作成から30日以上が経過し、誰もメールアドレスを確認しておらず、一度もログインしていません。自動クリーンアップはオンです：それぞれに警告メールが送られ、誰もログインしなければ14日後に削除されます。社内用・ロック済み・保護されたワークスペースには一切手を触れません。',
    'status_active' => '有効',
    'status_trialing' => '無料トライアル中',
    'status_suspended' => '利用停止中',
    'status_cancelled' => '解約済み',
    'status_archived' => 'アーカイブ済み',
    'subscription_trialing' => '無料トライアル中',
    'subscription_active' => '有効 — 請求中',
    'subscription_past_due' => '支払期限超過',
    'subscription_canceled' => '解約済み',
    'subscription_incomplete' => '未完了',
    'subscription_paused' => '一時停止中',
    'plan_on_free_trial' => ':plan · 無料トライアル',
    'plan_complimentary' => ':plan · 無償提供',
];
