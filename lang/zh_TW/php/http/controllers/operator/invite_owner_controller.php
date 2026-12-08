<?php

// I18N-01 — zh_TW translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => '組織已暫停——目前邀請功能為唯讀。',
    'password_required' => '請輸入密碼以送出邀請。',
    'password_wrong' => '密碼不正確——請輸入您登入時使用的密碼。',
    'name_required' => '請輸入對方的姓名或公司名稱。',
    'email_required' => '請輸入接收邀請的電子郵件地址。',
    'email_invalid' => '電子郵件地址格式不正確。',
    'commission_range' => '佣金必須是 0 到 100 之間的數字。',
    'unit_owned_by' => ':unit（業主：:owner）',
    'another_owner' => '其他業主',
    'units_already_owned' => '{1}:units 已有業主。房間的業主決定誰會收到該房間的撥款，因此邀請只能指定尚無業主的房間。|[0,*]:units 已有業主。房間的業主決定誰會收到該房間的撥款，因此邀請只能指定尚無業主的房間。',
    'email_cannot_be_invited' => '無法邀請此電子郵件——它可能已有 Vyrobel 帳號。',
    'invite_sent' => '邀請已寄送至 :email。',
    'invite_saved_no_mail' => '已儲存 :email 的邀請。Vyrobel 目前尚未寄送電子郵件，因此對方尚未收到通知。',
    'invite_saved_undeliverable' => '已儲存 :email 的邀請，但該地址無法接收電子郵件，因此未寄出任何內容。請檢查地址，取消此邀請，再以正確的地址重新邀請。',
    'invite_saved_mail_failed' => '已儲存 :email 的邀請，但目前無法寄出電子郵件，因此對方尚未收到通知。請於幾分鐘後使用「重新寄送」。',
];
