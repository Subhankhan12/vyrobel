<?php

// I18N-01 — ja translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => 'サブスクリプションの支払いに失敗しました',
    'preheader' => 'すべての機能を引き続き利用するには、:dateまでに未払いの請求書を支払ってください。',
    'heading' => 'サブスクリプションの支払いに失敗しました',
    'body' => ':organizationのサブスクリプションの支払いを処理できませんでした。:dateまではすべて通常どおり利用でき、その間にStripeがカードへの請求を再試行します。「請求」ページから、同じカードまたは新しいカードを使って未払いの請求書をご自身で支払うこともできます。',
    'after' => 'それまでに支払いが完了しない場合、ワークスペースは読み取り専用になります。すべて閲覧でき、滞在中のゲストのチェックアウトも可能ですが、支払いが完了するまで新規予約、編集、公開予約ページは停止します。',
    'cta' => '請求書の支払い',
    'why' => 'このワークスペースの請求を管理できるため、このメールをお送りしています。',
];
