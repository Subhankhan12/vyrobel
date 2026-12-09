<?php

// I18N-01 — vi translation of lang/en/php/http/controllers/reservation_folio_action_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'card_link_ready' => 'Liên kết thanh toán đã sẵn sàng — sao chép bên dưới và gửi cho khách. Khoản thanh toán sẽ hiển thị tại đây khi Stripe xác nhận.',
    'card_link_nothing_due' => 'Đặt phòng này không còn khoản nào phải thanh toán nên không cần tạo liên kết thanh toán.',
    'card_link_over_balance' => 'Liên kết thanh toán tối đa bằng số tiền còn phải thanh toán: :amount.',
    'card_link_no_stripe' => 'Thanh toán thẻ cần tài khoản Stripe của tổ chức này được thiết lập và phê duyệt (“Gói & hóa đơn” → “Nhận thanh toán thẻ”). Trong lúc đó, vui lòng ghi nhận tiền mặt hoặc chuyển khoản ngân hàng.',
    'card_link_failed' => 'Chúng tôi chưa thể tạo liên kết thanh toán lúc này — vui lòng thử lại sau một phút.',
    'card_link_processing' => 'Một khoản thanh toán thẻ cho đặt phòng này đang được xử lý. Kết quả sẽ sớm hiển thị tại đây.',
    'card_link_emailed' => 'Liên kết cũng đã được gửi qua email cho khách.',
    'card_link_email_full_only' => 'Chưa gửi qua email: email ghi toàn bộ số tiền còn phải thanh toán, nên chỉ được gửi kèm liên kết cho toàn bộ số tiền đó.',
    'card_link_email_no_address' => 'Chưa gửi qua email: khách chưa có địa chỉ email trong hồ sơ.',
    'card_link_email_turned_off' => 'Chưa gửi qua email: email thanh toán đã bị tắt cho chỗ nghỉ này hoặc do khách tắt.',
    'card_link_email_mail_off' => 'Chưa gửi qua email: email hiện đang tắt trên máy chủ này — vui lòng tự gửi liên kết.',
    'payment_amount_invalid' => 'Vui lòng nhập số tiền thanh toán lớn hơn 0.',
    'payment_recorded' => 'Đã ghi nhận thanh toán.',
    'charge_amount_invalid' => 'Vui lòng nhập số tiền khoản phí lớn hơn 0.',
    'charge_added' => 'Đã thêm khoản phí.',
    'refund_only_settled' => 'Chỉ có thể hoàn tiền cho khoản thanh toán đã hoàn tất.',
    'already_fully_refunded' => 'Khoản thanh toán này đã được hoàn tiền toàn bộ.',
    'refund_amount_invalid' => 'Vui lòng nhập số tiền hoàn lớn hơn 0.',
    'refund_exceeds' => 'Đã từ chối hoàn tiền — khoản thanh toán này chỉ còn có thể hoàn :amount :currency.',
    'refund_issued' => 'Đã hoàn tiền.',
    'billed_to_account' => 'Đã ghi nợ vào tài khoản :account. Số dư vẫn được ghi nợ cho đến khi bên đó thanh toán.',
    'returned_to_guest' => 'Đã chuyển lại vào folio của khách.',
    'hold_released' => 'Đã giải phóng khoản cấp phép trước — thẻ của khách đã được giải phóng và không bị trừ tiền.',
];
