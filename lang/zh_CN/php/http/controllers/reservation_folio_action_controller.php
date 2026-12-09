<?php

// I18N-01 — zh_CN translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => '付款链接已就绪——请在下方复制并发送给客人。Stripe 确认付款后，款项会显示在这里。',
    'card_link_nothing_due' => '该预订没有欠款，因此无需生成付款链接。',
    'card_link_over_balance' => '付款链接的金额最多为尚欠金额：:amount。',
    'card_link_no_stripe' => '银行卡付款需要先设置此组织的 Stripe 账户并通过审核（计费 → 银行卡收款）。在此期间，请登记现金或银行转账。',
    'card_link_failed' => '暂时无法生成付款链接——请稍后再试。',
    'card_link_processing' => '该预订已有一笔银行卡付款正在处理，结果将很快显示在这里。',
    'card_link_emailed' => '链接也已通过邮件发送给客人。',
    'card_link_email_full_only' => '未通过邮件发送：邮件中写明的是全部余额，因此只有全额付款链接才会随邮件发送。',
    'card_link_email_no_address' => '未通过邮件发送：客人没有登记邮箱。',
    'card_link_email_turned_off' => '未通过邮件发送：此门店或客人已关闭付款邮件。',
    'card_link_email_mail_off' => '未通过邮件发送：此服务器目前已关闭邮件发送——请自行发送链接。',
    'payment_amount_invalid' => '请输入大于零的付款金额。',
    'payment_recorded' => '收款已登记。',
    'charge_amount_invalid' => '请输入大于零的消费金额。',
    'charge_added' => '消费已添加。',
    'refund_only_settled' => '只有已结算的付款才能退款。',
    'already_fully_refunded' => '该付款已全额退款。',
    'refund_amount_invalid' => '请输入大于零的退款金额。',
    'refund_exceeds' => '退款被拒绝——该付款仅剩 :amount :currency 可退。',
    'refund_issued' => '退款已发放。',
    'billed_to_account' => '已记入 :account。在对方付款之前，余额仍为欠款。',
    'returned_to_guest' => '已退回客人账单。',
    'hold_released' => '预授权已释放——客人的银行卡已被释放，未产生任何扣款。',
];
