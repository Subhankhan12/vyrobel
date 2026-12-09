<?php

// I18N-01 — ko translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => '이 워크스페이스는 현재 읽기 전용이므로 아무것도 변경되지 않았습니다.',
    'not_set_up' => '채널 연결이 아직 켜져 있지 않아 아무것도 전송되지 않았습니다.',
    'not_connected' => '이 숙소는 아직 Channex에 연결되지 않았습니다.',
    'channex_refused' => 'Channex에서 요청을 거부했습니다. 여기에서는 아무것도 변경되지 않았습니다. 잠시 후 다시 시도해 주세요.',
    'channex_unreachable' => 'Channex에 연결할 수 없습니다. 여기에서는 아무것도 변경되지 않았습니다. 잠시 후 다시 시도해 주세요.',
    'connect_started' => ':property 숙소를 Channex에 연결하는 중입니다. 1~2분 정도 걸리며, 완료되면 페이지에 표시됩니다.',
    'sync_started' => '지금 Channex로 전체 데이터를 전송하는 중입니다: 향후 500일 동안의 잔여 객실, 요금, 제한.',
    'sync_once_a_day' => '지난 24시간 안에 이미 전체 데이터를 전송했습니다. Channex는 전체 전송을 하루에 한 번만 허용하며, 변경 사항은 계속 자동으로 전송됩니다.',
    'refreshed' => 'Channex에서 채널 목록을 다시 불러왔습니다.',
    'unknown_ota' => '해당 채널이 이 숙소의 목록에 없습니다. 목록을 다시 불러온 후 다시 시도하세요.',
    'ota_on' => '채널이 켜졌습니다. 이제 잔여 객실과 요금을 받고, 예약을 여기로 보냅니다.',
    'ota_off' => '채널이 꺼졌습니다. 더 이상 잔여 객실과 요금을 받지 않습니다.',
    'disconnected' => '연결이 해제되었습니다. 이 숙소의 정보는 더 이상 Channex로 전송되지 않으며, Channex에서 계속 보내는 예약은 그대로 받습니다.',
    'retry_started' => '해당 예약을 다시 가져오는 중입니다.',
    'nothing_to_retry' => '다시 시도할 항목이 없습니다. 예약을 이미 가져왔거나 자동으로 재시도하는 중입니다.',
];
