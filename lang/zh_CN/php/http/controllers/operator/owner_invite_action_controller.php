<?php

// I18N-01 — zh_CN translation of lang/en/php/http/controllers/operator/owner_invite_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'password_required' => '请输入您的密码以重新发送邀请。',
    'password_wrong' => '密码不正确——请输入您登录时使用的密码。',
    'cannot_resend' => '无法重新发送该邀请——该邮箱可能已有 Vyrobel 账号。',
    'resent_valid_until' => '已重新向 :email 发送邀请——新链接有效期至 :date。',
    'resent_valid_7_days' => '已重新向 :email 发送邀请——新链接 7 天内有效。',
    'already_used_or_cancelled' => '该邀请已被使用或已取消。',
    'invite_cancelled' => '已取消发送至 :email 的邀请——该链接已失效。',
    'workspace_paused' => '组织已暂停——目前无法发送或取消邀请。',
    'resend_undeliverable' => ':email 无法接收邮件，因此未发送任何内容。请检查地址，取消此邀请，再用正确的地址重新邀请。',
    'resend_mail_failed' => '暂时无法向 :email 发送邮件——未送达任何内容。请几分钟后再次使用“重新发送”。',
];
