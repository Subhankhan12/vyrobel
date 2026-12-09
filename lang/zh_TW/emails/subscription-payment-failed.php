<?php

// I18N-01 — zh_TW translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => '您的訂閱付款失敗',
    'preheader' => '請於 :date 前支付未付發票，以保留完整功能。',
    'heading' => '您的訂閱付款失敗',
    'body' => '我們無法收取 :organization 的訂閱款項。:date 前所有功能都可正常使用，期間 Stripe 會再次嘗試向該信用卡扣款。您也可以自行在「帳務」頁面以同一張或新的信用卡支付未付發票。',
    'after' => '若屆時仍未付款成功，組織將轉為唯讀：您仍可檢視所有內容並為住宿中房客辦理退房，但新訂房、編輯功能與訂房頁面都會停止，直到付清為止。',
    'cta' => '支付發票',
    'why' => '您收到此郵件，是因為您可以管理此組織的帳務。',
];
