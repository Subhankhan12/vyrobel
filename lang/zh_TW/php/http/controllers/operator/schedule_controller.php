<?php

// I18N-01 — zh_TW translation of lang/en/php/http/controllers/operator/schedule_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'shift_updated' => '班別已更新。',
    'shift_moved' => '班別已移動。',
    'bulk_added' => '{1}已新增 :count 個班別。|[0,*]已新增 :count 個班別。',
    'bulk_changed' => '{1}已變更 :count 個現有班別。|[0,*]已變更 :count 個現有班別。',
    'bulk_unchanged' => '{1}:count 個班別已是此設定。|[0,*]:count 個班別已是此設定。',
    'bulk_cleared' => '{1}已清除 :count 個班別。|[0,*]已清除 :count 個班別。',
    'bulk_nothing_to_clear' => '所選日期沒有可清除的班別。',
    'bulk_refused' => '{1}未儲存任何班別——有 :count 個班別與已核准的請假衝突：|[0,*]未儲存任何班別——有 :count 個班別與已核准的請假衝突：',
    'bulk_conflict_line' => ':name 在 :date 有已核准的請假。',
    'bulk_conflicts_more' => '{1}…另有 :count 項衝突。|[0,*]…另有 :count 項衝突。',
    'bulk_days_too_many' => '{1}每次儲存最多涵蓋 :max 天——請減少天數。|[0,*]每次儲存最多涵蓋 :max 天——請減少天數。',
    'bulk_too_large' => '{1}每次儲存最多 :max 個班別——請減少人員或天數。|[0,*]每次儲存最多 :max 個班別——請減少人員或天數。',
    'bulk_not_on_roster' => '所選人員中有人不在此團隊的排班表上——請重新選擇團隊成員。',
    'bulk_choose_both' => '請至少選擇一名團隊成員和一天。',
    'time_off_requested' => '請假申請已送出。',
    'leave_added' => '已新增請假。',
    'time_off_approved' => '請假已核准。',
    'time_off_declined' => '請假已駁回。',
    'week_published' => '本週排班已發布——已通知團隊。',
    'open_shift_added' => '已新增待認領班別。',
    'open_shift_assigned' => '待認領班別已指派。',
    'open_shift_removed' => '待認領班別已移除。',
    'pdf_leave_kind' => '請假',
    'pdf_status_approved' => '已核准',
    'pdf_status_pending' => '待審核',
    'read_only' => '您的組織目前為唯讀狀態——排班已暫停。',
];
