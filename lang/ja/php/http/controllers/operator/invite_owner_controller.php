<?php

// I18N-01 — ja translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => 'ワークスペースが一時停止中のため、現在、招待はできません。',
    'password_required' => '招待を送信するには、パスワードを入力してください。',
    'password_wrong' => 'パスワードが正しくありません。ログイン時のパスワードを入力してください。',
    'name_required' => '個人名または会社名を入力してください。',
    'email_required' => '招待の送信先メールアドレスを入力してください。',
    'email_invalid' => '有効なメールアドレスではないようです。',
    'commission_range' => '手数料は0〜100の数値で入力してください。',
    'unit_owned_by' => ':unit（オーナー：:owner）',
    'another_owner' => '別のオーナー',
    'units_already_owned' => '{1}:unitsにはすでにオーナーがいます。客室のオーナーによって送金先が決まるため、招待で割り当てられるのはオーナーのいない客室のみです。|[0,*]:unitsにはすでにオーナーがいます。客室のオーナーによって送金先が決まるため、招待で割り当てられるのはオーナーのいない客室のみです。',
    'email_cannot_be_invited' => 'このメールアドレスは招待できません。すでにVyrobelアカウントがある可能性があります。',
    'invite_sent' => ':emailに招待を送信しました。',
    'invite_saved_no_mail' => ':emailへの招待を保存しました。Vyrobelからのメール送信はまだ行われていないため、相手にはまだ連絡されていません。',
    'invite_saved_undeliverable' => ':emailへの招待を保存しましたが、このアドレスはメールを受信できないため、何も送信されていません。アドレスを確認し、この招待をキャンセルしてから、正しいアドレスに招待を送ってください。',
    'invite_saved_mail_failed' => ':emailへの招待を保存しましたが、現在メールを送信できなかったため、相手にはまだ連絡されていません。数分後に「再送信」を使用してください。',
];
