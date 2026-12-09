<?php

// I18N-01 — zh_CN translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => '您的订阅付款失败',
    'preheader' => '请在 :date 前支付未结发票，以保持完整访问权限。',
    'heading' => '您的订阅付款失败',
    'body' => '我们未能为 :organization 收取订阅费用。在 :date 之前一切照常运行，期间 Stripe 会再次尝试从该银行卡扣款。您也可以在“计费”页面自行支付未结发票，使用同一张卡或新卡均可。',
    'after' => '如果届时付款仍未成功，组织将变为只读：您仍可查看所有内容，并为在住客人办理退房，但新预订、编辑和预订页面都将停止，直到付款完成。',
    'cta' => '支付发票',
    'why' => '您收到此邮件，是因为您可以管理此组织的计费。',
];
