<?php

// I18N-01 — ko translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => '결제 링크가 준비되었습니다 — 아래에서 복사해 고객에게 보내세요. Stripe에서 결제가 확인되면 여기에 표시됩니다.',
    'card_link_nothing_due' => '이 예약에는 미결제 금액이 없어 결제 링크를 만들 필요가 없습니다.',
    'card_link_over_balance' => '결제 링크 금액은 남은 미결제 금액을 넘을 수 없습니다: :amount.',
    'card_link_no_stripe' => '카드 결제를 받으려면 이 워크스페이스의 Stripe 계정이 설정되고 승인되어야 합니다(“결제” → 카드 결제 수납). 그동안에는 현금 또는 계좌 이체로 등록하세요.',
    'card_link_failed' => '지금은 결제 링크를 만들 수 없습니다 — 잠시 후 다시 시도해 주세요.',
    'card_link_processing' => '이 예약의 카드 결제가 이미 처리 중입니다. 곧 여기에 결과가 표시됩니다.',
    'card_link_emailed' => '고객에게 이메일로도 보냈습니다.',
    'card_link_email_full_only' => '이메일로 보내지 않았습니다: 이메일에는 전체 잔액이 표시되므로 전체 잔액에 대한 링크일 때만 함께 발송됩니다.',
    'card_link_email_no_address' => '이메일로 보내지 않았습니다: 고객의 이메일 주소가 등록되어 있지 않습니다.',
    'card_link_email_turned_off' => '이메일로 보내지 않았습니다: 이 숙소 또는 고객이 결제 이메일을 꺼 두었습니다.',
    'card_link_email_mail_off' => '이메일로 보내지 않았습니다: 현재 이 서버에서 이메일 발송이 꺼져 있습니다 — 링크를 직접 보내세요.',
    'payment_amount_invalid' => '0보다 큰 결제 금액을 입력하세요.',
    'payment_recorded' => '결제가 등록되었습니다.',
    'charge_amount_invalid' => '0보다 큰 요금 항목 금액을 입력하세요.',
    'charge_added' => '요금 항목이 추가되었습니다.',
    'refund_only_settled' => '정산 완료된 결제만 환불할 수 있습니다.',
    'already_fully_refunded' => '해당 결제는 이미 전액 환불되었습니다.',
    'refund_amount_invalid' => '0보다 큰 환불 금액을 입력하세요.',
    'refund_exceeds' => '환불이 거부되었습니다. 해당 결제에서 환불 가능한 금액은 :amount :currency만 남아 있습니다.',
    'refund_issued' => '환불이 처리되었습니다.',
    'billed_to_account' => ':account 계정으로 청구했습니다. 결제될 때까지 잔액은 미결제 상태로 남습니다.',
    'returned_to_guest' => '고객 폴리오로 되돌렸습니다.',
    'hold_released' => '가승인이 해제되었습니다 — 고객 카드의 가승인이 풀렸으며 아무 금액도 결제되지 않았습니다.',
];
