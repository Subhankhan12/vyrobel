<?php

// I18N-01 — ko translation of lang/en/php/http/controllers/operator/reservation_create_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => '워크스페이스가 일시 중지되었습니다(읽기 전용) — 재개할 때까지 새 예약을 받을 수 없습니다. “결제” 페이지에서 재개하세요.',
    'invalid_dates' => '올바른 체크인 날짜와 체크아웃 날짜를 선택하세요.',
    'too_many_nights' => '예약은 최대 :max박까지 가능합니다 — 더 짧은 숙박 기간을 선택하세요.',
    'choose_room_and_unit' => '숙박할 객실 유형과 객실을 선택하세요.',
    'room_type_unavailable' => '해당 객실 유형은 예약할 수 없습니다.',
    'room_not_free_or_unpriced' => '해당 객실은 이용할 수 없거나, 이 날짜 중 요금이 없는 날이 있습니다. 목록에서 객실을 다시 선택하세요.',
    'unit_no_longer_free' => '해당 객실은 이 날짜에 더 이상 비어 있지 않습니다 — 다른 객실을 선택하세요.',
    'card_coming_soon' => '카드 결제는 곧 제공 예정입니다 — 지금은 현금이나 계좌 이체로 받거나, 나중에 폴리오에서 결제를 등록하세요.',
    'no_payment_permission' => '결제를 등록할 권한이 없습니다.',
    'invalid_payment_amount' => '올바른 결제 금액을 입력하세요(예: 150 또는 150.00).',
    'nightly_rate_not_allowed' => '예약되지 않았습니다 — 예약의 1박 요금은 요금 관리 권한이 있는 담당자만 변경할 수 있습니다. 표시된 요금으로 예약하세요.',
    'unpriced_needs_rate' => '예약되지 않았습니다 — 이 날짜에는 “요금 및 잔여 객실”에 설정된 요금이 없습니다. 이 예약의 1박 요금을 입력하거나, 먼저 “요금 및 잔여 객실”에서 요금을 설정하세요.',
    'invalid_nightly_rate' => '예약되지 않았습니다 — 1박 요금은 0보다 크고 :max 이하인 금액으로 입력하세요(예: 120 또는 120.50).',
    'choose_override_reason' => '그래도 예약하려면 목록에서 사유를 선택하세요.',
    'override_note_required' => '메모에 사유를 입력하세요 — “기타”를 선택한 경우 필수입니다.',
    'dates_restricted' => '예약되지 않았습니다 — 예약이 제한된 날짜입니다. 아래에서 사유를 선택해 그래도 예약하거나, 1단계에서 날짜를 변경하세요.',
    'unit_just_taken' => '해당 객실이 방금 이 날짜에 예약되었습니다 — 예약이 생성되지 않았습니다. 다른 객실을 선택하세요.',
    'reservation_created' => ':reference 예약이 생성되었습니다.',
    'credit_applied' => ':amount의 지갑 잔액이 적용되었습니다.',
    'recorded_as_paid' => ':amount 금액을 결제 완료로 기록했습니다.',
    'walk_in_checked_in' => ':reference 워크인 예약을 체크인했습니다.',
    'walk_in_created' => ':reference 워크인 예약이 생성되었습니다.',
    'guest_not_found' => '해당 고객을 찾을 수 없습니다 — 다시 검색하세요.',
    'choose_or_name_guest' => '기존 고객을 선택하거나, 새 고객의 이름을 입력하세요.',
    'invalid_guest_email' => '고객 이메일 주소가 올바르지 않습니다.',
    'guest_email_exists' => '이 이메일을 사용하는 고객이 이미 있습니다(:name). 이메일을 다시 입력한 다음 “이 고객 사용” 버튼 또는 “새 고객 만들기” 버튼을 선택하세요.',
];
