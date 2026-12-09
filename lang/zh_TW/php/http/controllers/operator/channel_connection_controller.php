<?php

// I18N-01 — zh_TW translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => '此組織目前為唯讀，因此未做任何變更。',
    'not_set_up' => '通路串接尚未開啟，因此未傳送任何內容。',
    'not_connected' => '此館別尚未串接 Channex。',
    'channex_refused' => 'Channex 拒絕了此請求。此處未做任何變更；請於一分鐘後再試一次。',
    'channex_unreachable' => '無法連線至 Channex。此處未做任何變更；請於一分鐘後再試一次。',
    'connect_started' => '正在將 :property 串接到 Channex。這需要一兩分鐘；完成後頁面會顯示。',
    'sync_started' => '正在將所有內容傳送到 Channex：未來 500 天的可售房數、房價與限制。',
    'sync_once_a_day' => '過去 24 小時內已全部傳送過。Channex 每天只允許一次完整傳送；變更仍會自動持續傳送。',
    'refreshed' => '已從 Channex 重新讀取通路清單。',
    'unknown_ota' => '該通路不在此館別的清單中。請重新讀取清單後再試一次。',
    'ota_on' => '通路已啟用。現在會接收可售房數與房價，並將其訂房傳送到這裡。',
    'ota_off' => '通路已停用。將不再接收可售房數與房價。',
    'disconnected' => '已中斷串接。之後不會再為此館別傳送任何內容到 Channex；Channex 仍傳來的訂房依然會匯入。',
    'retry_started' => '正在重試該筆訂房。',
    'nothing_to_retry' => '沒有需要重試的項目：該訂房已匯入，或仍在自動重試中。',
];
