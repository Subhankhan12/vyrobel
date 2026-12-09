<?php

// I18N-01 — ko translation of lang/en/emails/subscription-payment-failed.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'title' => '구독 결제에 실패했습니다',
    'preheader' => '모든 기능을 계속 사용하려면 :date까지 미결제 청구서를 결제하세요.',
    'heading' => '구독 결제에 실패했습니다',
    'body' => ':organization의 구독 결제를 처리하지 못했습니다. :date까지는 모든 기능이 정상적으로 작동하며, 그동안 Stripe에서 카드 결제를 다시 시도합니다. “결제” 페이지에서 같은 카드나 새 카드로 미결제 청구서를 직접 결제할 수도 있습니다.',
    'after' => '그때까지 결제가 완료되지 않으면 워크스페이스가 읽기 전용으로 전환됩니다. 모든 내용을 보고 투숙 중 고객을 체크아웃할 수는 있지만, 결제가 완료될 때까지 신규 예약, 수정, 예약 사이트가 중지됩니다.',
    'cta' => '청구서 결제',
    'why' => '이 워크스페이스의 청구를 관리할 수 있는 사용자이므로 이 이메일이 발송되었습니다.',
];
