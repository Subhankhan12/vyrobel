<?php

// I18N-01 — ko translation of lang/en/php/http/controllers/operator/invite_owner_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'workspace_paused' => '워크스페이스가 일시 중지되었습니다 — 현재 사용자 초대는 읽기 전용입니다.',
    'password_required' => '초대를 보내려면 비밀번호를 입력하세요.',
    'password_wrong' => '비밀번호가 올바르지 않습니다 — 로그인할 때 사용하는 비밀번호를 입력하세요.',
    'name_required' => '개인 또는 회사 이름을 입력하세요.',
    'email_required' => '초대를 받을 이메일 주소를 입력하세요.',
    'email_invalid' => '올바른 이메일 주소가 아닙니다.',
    'commission_range' => '수수료는 0에서 100 사이의 숫자여야 합니다.',
    'unit_owned_by' => ':unit(소유주: :owner)',
    'another_owner' => '다른 소유주',
    'units_already_owned' => '{1}이미 소유주가 있는 객실: :units. 객실의 소유주에 따라 지급 대상이 정해지므로, 초대에는 소유주가 없는 객실만 포함할 수 있습니다.|[0,*]이미 소유주가 있는 객실: :units. 객실의 소유주에 따라 지급 대상이 정해지므로, 초대에는 소유주가 없는 객실만 포함할 수 있습니다.',
    'email_cannot_be_invited' => '이 이메일은 초대할 수 없습니다 — 이미 Vyrobel 계정이 있을 수 있습니다.',
    'invite_sent' => ':email 주소로 초대를 보냈습니다.',
    'invite_saved_no_mail' => ':email 주소에 대한 초대를 저장했습니다. 아직 Vyrobel에서 이메일을 보내지 않으므로 초대받은 사람에게는 알려지지 않았습니다.',
    'invite_saved_undeliverable' => ':email 주소에 대한 초대를 저장했지만, 이 주소는 이메일을 받을 수 없어 아무것도 발송되지 않았습니다. 주소를 확인하고 이 초대를 취소한 다음 올바른 주소로 다시 초대하세요.',
    'invite_saved_mail_failed' => ':email 주소에 대한 초대를 저장했지만, 지금은 이메일을 보낼 수 없어 초대받은 사람에게는 알려지지 않았습니다. 몇 분 후 “재발송” 버튼을 사용하세요.',
];
