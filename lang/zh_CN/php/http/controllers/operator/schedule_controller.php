<?php

// I18N-01 — zh_CN translation of lang/en/php/http/controllers/operator/schedule_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'shift_updated' => '班次已更新。',
    'shift_moved' => '班次已移动。',
    'bulk_added' => '{1}已添加 :count 个班次。|[0,*]已添加 :count 个班次。',
    'bulk_changed' => '{1}已更改 :count 个现有班次。|[0,*]已更改 :count 个现有班次。',
    'bulk_unchanged' => '{1}:count 个班次已是此设置。|[0,*]:count 个班次已是此设置。',
    'bulk_cleared' => '{1}已清除 :count 个班次。|[0,*]已清除 :count 个班次。',
    'bulk_nothing_to_clear' => '所选日期没有可清除的班次。',
    'bulk_refused' => '{1}未保存任何班次——有 :count 个班次与已批准的请假冲突：|[0,*]未保存任何班次——有 :count 个班次与已批准的请假冲突：',
    'bulk_conflict_line' => ':name 在 :date 有已批准的请假。',
    'bulk_conflicts_more' => '{1}…另有 :count 项冲突。|[0,*]…另有 :count 项冲突。',
    'bulk_days_too_many' => '{1}每次保存最多 :max 天——请减少所选天数。|[0,*]每次保存最多 :max 天——请减少所选天数。',
    'bulk_too_large' => '{1}每次保存最多 :max 个班次——请减少所选人员或天数。|[0,*]每次保存最多 :max 个班次——请减少所选人员或天数。',
    'bulk_not_on_roster' => '所选人员中有人不在此团队的排班表上——请重新选择团队成员。',
    'bulk_choose_both' => '请至少选择一位团队成员和一天。',
    'time_off_requested' => '请假申请已提交。',
    'leave_added' => '请假已添加。',
    'time_off_approved' => '请假已批准。',
    'time_off_declined' => '请假已拒绝。',
    'week_published' => '周排班已发布——已通知团队。',
    'open_shift_added' => '待认领班次已添加。',
    'open_shift_assigned' => '待认领班次已分配。',
    'open_shift_removed' => '待认领班次已移除。',
    'pdf_leave_kind' => '请假',
    'pdf_status_approved' => '已批准',
    'pdf_status_pending' => '待处理',
    'read_only' => '您的组织目前为只读状态——排班已暂停。',
];
