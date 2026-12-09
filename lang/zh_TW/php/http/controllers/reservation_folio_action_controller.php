<?php

// I18N-01 — zh_TW translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => '付款連結已建立——請複製下方連結並傳送給房客。Stripe 確認後，付款就會顯示在這裡。',
    'card_link_nothing_due' => '此訂房沒有待付金額，因此無須建立付款連結。',
    'card_link_over_balance' => '付款連結的金額最多只能等於待付金額：:amount。',
    'card_link_no_stripe' => '信用卡付款需要先設定此組織的 Stripe 帳戶並通過審核（「帳務」→「信用卡收款」）。在此之前，請記錄現金或銀行轉帳。',
    'card_link_failed' => '我們目前無法建立付款連結——請於一分鐘後再試一次。',
    'card_link_processing' => '此訂房已有一筆信用卡付款正在處理中，結果很快就會顯示在這裡。',
    'card_link_emailed' => '也已透過電子郵件寄給房客。',
    'card_link_email_full_only' => '未寄送電子郵件：郵件內容列出全部餘額，因此只會隨全額付款連結寄出。',
    'card_link_email_no_address' => '未寄送電子郵件：房客沒有登記電子郵件地址。',
    'card_link_email_turned_off' => '未寄送電子郵件：此館別或房客已關閉付款通知郵件。',
    'card_link_email_mail_off' => '未寄送電子郵件：此伺服器目前已關閉郵件寄送——請自行傳送連結。',
    'payment_amount_invalid' => '請輸入大於零的付款金額。',
    'payment_recorded' => '付款已記錄。',
    'charge_amount_invalid' => '請輸入大於零的消費金額。',
    'charge_added' => '已新增消費。',
    'refund_only_settled' => '只有已完成收款的付款才能退款。',
    'already_fully_refunded' => '此筆付款已全額退款。',
    'refund_amount_invalid' => '請輸入大於零的退款金額。',
    'refund_exceeds' => '已拒絕此次退款——該筆付款僅剩 :amount :currency 可退款。',
    'refund_issued' => '退款已辦理。',
    'billed_to_account' => '已記入帳戶 :account。在對方付款前，餘額仍為待付金額。',
    'returned_to_guest' => '已退回房客的帳單。',
    'hold_released' => '預先授權已釋放——房客的信用卡已恢復可用額度，未扣款。',
];
