<?php

// I18N-01 — ja translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => '支払いリンクの準備ができました。下でコピーしてゲストに送ってください。Stripeで支払いが確認されると、ここに表示されます。',
    'card_link_nothing_due' => 'この予約には未払い額がないため、支払いリンクを作成する必要はありません。',
    'card_link_over_balance' => '支払いリンクの金額は未払い額までです：:amount。',
    'card_link_no_stripe' => 'カード決済には、このワークスペースのStripeアカウントの設定と承認が必要です（「請求」→「カード決済の受付」）。それまでは現金または銀行振込を記録してください。',
    'card_link_failed' => '現在、支払いリンクを作成できません。しばらくしてからもう一度お試しください。',
    'card_link_processing' => 'この予約のカード決済はすでに処理中です。まもなくここに結果が表示されます。',
    'card_link_emailed' => 'ゲストにもメールで送信しました。',
    'card_link_email_full_only' => 'メールでは送信されていません。メールには残額の全額が記載されるため、全額分の支払いリンクの場合のみ送信されます。',
    'card_link_email_no_address' => 'メールでは送信されていません。ゲストのメールアドレスが登録されていません。',
    'card_link_email_turned_off' => 'メールでは送信されていません。この施設またはゲストが支払いメールをオフにしています。',
    'card_link_email_mail_off' => 'メールでは送信されていません。現在このサーバーではメール送信がオフになっています。リンクはご自身で送ってください。',
    'payment_amount_invalid' => '0より大きい入金額を入力してください。',
    'payment_recorded' => '入金を記録しました。',
    'charge_amount_invalid' => '0より大きい請求額を入力してください。',
    'charge_added' => '請求項目を追加しました。',
    'refund_only_settled' => '返金できるのは決済済みの支払いのみです。',
    'already_fully_refunded' => 'この支払いはすでに全額返金済みです。',
    'refund_amount_invalid' => '0より大きい返金額を入力してください。',
    'refund_exceeds' => '返金を拒否しました。この支払いで返金できる残りは:amount :currencyのみです。',
    'refund_issued' => '返金しました。',
    'billed_to_account' => ':accountに請求しました。支払われるまで残額は未払いのままです。',
    'returned_to_guest' => 'ゲストのフォリオに戻しました。',
    'hold_released' => '与信を解放しました。ゲストのカードの利用枠が元に戻り、請求は発生していません。',
];
