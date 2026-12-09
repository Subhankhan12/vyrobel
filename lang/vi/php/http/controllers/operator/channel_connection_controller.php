<?php

// I18N-01 — vi translation of lang/en/php/http/controllers/operator/channel_connection_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'read_only' => 'Tổ chức này hiện đang ở chế độ chỉ đọc nên không có gì thay đổi.',
    'not_set_up' => 'Kết nối kênh chưa được bật nên chưa gửi gì.',
    'not_connected' => 'Chỗ nghỉ này chưa kết nối với Channex.',
    'channex_refused' => 'Channex đã từ chối yêu cầu. Không có gì thay đổi ở đây; vui lòng thử lại sau một phút.',
    'channex_unreachable' => 'Không thể kết nối tới Channex. Không có gì thay đổi ở đây; vui lòng thử lại sau một phút.',
    'connect_started' => 'Đang kết nối chỗ nghỉ :property với Channex. Việc này mất một hai phút; trang sẽ hiển thị khi hoàn tất.',
    'sync_started' => 'Đang gửi toàn bộ đến Channex: tình trạng phòng trống, giá và hạn chế cho 500 ngày tới.',
    'sync_once_a_day' => 'Toàn bộ dữ liệu đã được gửi trong 24 giờ qua. Channex chỉ cho phép gửi toàn bộ một lần mỗi ngày; các thay đổi vẫn tự động được gửi đi.',
    'refreshed' => 'Đã đọc lại danh sách kênh từ Channex.',
    'unknown_ota' => 'Kênh đó không có trong danh sách của chỗ nghỉ này. Vui lòng đọc lại danh sách rồi thử lại.',
    'ota_on' => 'Đã bật kênh. Kênh giờ nhận tình trạng phòng trống và giá, đồng thời gửi đặt phòng về đây.',
    'ota_off' => 'Đã tắt kênh. Kênh ngừng nhận tình trạng phòng trống và giá.',
    'disconnected' => 'Đã ngắt kết nối. Sẽ không gửi gì thêm đến Channex cho chỗ nghỉ này; đặt phòng Channex vẫn gửi đến sẽ tiếp tục được nhận.',
    'retry_started' => 'Đang thử nhập lại đặt phòng đó.',
    'nothing_to_retry' => 'Không có gì để thử lại: đặt phòng đã được nhập, hoặc vẫn đang được tự động thử lại.',
];
