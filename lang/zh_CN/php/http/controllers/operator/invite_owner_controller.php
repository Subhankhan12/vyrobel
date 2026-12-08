<?php

// I18N-01 — zh_CN translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => '组织已暂停——邀请人员目前为只读。',
    'password_required' => '请输入您的密码以发送邀请。',
    'password_wrong' => '密码不正确——请输入您登录时使用的密码。',
    'name_required' => '请输入个人或公司名称。',
    'email_required' => '请输入接收邀请的邮箱地址。',
    'email_invalid' => '这看起来不是有效的邮箱地址。',
    'commission_range' => '佣金必须是 0 到 100 之间的数字。',
    'unit_owned_by' => ':unit（业主：:owner）',
    'another_owner' => '其他业主',
    'units_already_owned' => '{1}:units 已有业主。房间的业主决定款项打给谁，因此邀请只能分配尚无业主的房间。|[0,*]:units 已有业主。房间的业主决定款项打给谁，因此邀请只能分配尚无业主的房间。',
    'email_cannot_be_invited' => '无法邀请此邮箱——它可能已有 Vyrobel 账号。',
    'invite_sent' => '邀请已发送至 :email。',
    'invite_saved_no_mail' => '已为 :email 保存邀请。Vyrobel 目前尚未发送邮件，因此对方尚未收到通知。',
    'invite_saved_undeliverable' => '已为 :email 保存邀请，但该地址无法接收邮件，因此未发送任何内容。请检查地址，取消此邀请，再用正确的地址重新邀请。',
    'invite_saved_mail_failed' => '已为 :email 保存邀请，但邮件暂时无法发送，因此对方尚未收到通知。请几分钟后使用“重新发送”。',
];
