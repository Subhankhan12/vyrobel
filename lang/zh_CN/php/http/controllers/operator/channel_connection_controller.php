<?php

// I18N-01 — zh_CN translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => '此组织目前为只读，因此未做任何更改。',
    'not_set_up' => '渠道连接尚未开启，因此未发送任何内容。',
    'not_connected' => '此门店尚未连接到 Channex。',
    'channex_refused' => 'Channex 拒绝了请求。此处未做任何更改；请稍后再试。',
    'channex_unreachable' => '无法连接到 Channex。此处未做任何更改；请稍后再试。',
    'connect_started' => '正在将 :property 连接到 Channex。这需要一两分钟；完成后页面会显示。',
    'sync_started' => '正在向 Channex 发送全部内容：未来 500 天的可售房量、房价和限制条件。',
    'sync_once_a_day' => '过去 24 小时内已发送过全部内容。Channex 每天只允许一次完整发送；更改会继续自动发送。',
    'refreshed' => '已从 Channex 重新读取渠道列表。',
    'unknown_ota' => '该渠道不在此门店的列表中。请重新读取列表后再试。',
    'ota_on' => '渠道已开启。它现在会接收可售房量和房价，并将其预订发送到这里。',
    'ota_off' => '渠道已关闭。它将不再接收可售房量和房价。',
    'disconnected' => '已断开连接。此后不会再为此门店向 Channex 发送任何内容；Channex 仍发来的预订照常接收。',
    'retry_started' => '正在重新尝试导入该预订。',
    'nothing_to_retry' => '没有需要重试的内容：该预订已导入，或仍在自动重试中。',
];
