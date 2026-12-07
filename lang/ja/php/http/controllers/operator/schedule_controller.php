<?php

// I18N-01 — ja translation of lang/en/php/http/controllers/operator/schedule_controller.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'shift_updated' => 'シフトを更新しました。',
    'shift_moved' => 'シフトを移動しました。',
    'bulk_added' => '{1}:count件のシフトを追加しました。|[0,*]:count件のシフトを追加しました。',
    'bulk_changed' => '{1}既存のシフト:count件を変更しました。|[0,*]既存のシフト:count件を変更しました。',
    'bulk_unchanged' => '{1}:count件のシフトはすでに同じ設定でした。|[0,*]:count件のシフトはすでに同じ設定でした。',
    'bulk_cleared' => '{1}:count件のシフトを解除しました。|[0,*]:count件のシフトを解除しました。',
    'bulk_nothing_to_clear' => '選択した日に解除できるシフトはありませんでした。',
    'bulk_refused' => '{1}何も保存されませんでした。:count件のシフトが承認済みの休暇と重なっています：|[0,*]何も保存されませんでした。:count件のシフトが承認済みの休暇と重なっています：',
    'bulk_conflict_line' => ':nameは:dateに承認済みの休暇があります。',
    'bulk_conflicts_more' => '{1}…ほか:count件。|[0,*]…ほか:count件。',
    'bulk_days_too_many' => '{1}1回の保存で指定できるのは最大:max日です。日数を減らしてください。|[0,*]1回の保存で指定できるのは最大:max日です。日数を減らしてください。',
    'bulk_too_large' => '{1}1回の保存で入れられるシフトは最大:max件です。人数または日数を減らしてください。|[0,*]1回の保存で入れられるシフトは最大:max件です。人数または日数を減らしてください。',
    'bulk_not_on_roster' => '選択した人の中に、このチームのシフト表に登録されていない人がいます。チームメンバーを選び直してください。',
    'bulk_choose_both' => 'チームメンバーを1名以上、日付を1日以上選択してください。',
    'time_off_requested' => '休暇申請を送信しました。',
    'leave_added' => '休暇を追加しました。',
    'time_off_approved' => '休暇を承認しました。',
    'time_off_declined' => '休暇を却下しました。',
    'week_published' => '週を公開しました。チームに通知されました。',
    'open_shift_added' => '担当者未定のシフトを追加しました。',
    'open_shift_assigned' => '担当者未定のシフトを割り当てました。',
    'open_shift_removed' => '担当者未定のシフトを削除しました。',
    'pdf_leave_kind' => '休暇',
    'pdf_status_approved' => '承認済み',
    'pdf_status_pending' => '承認待ち',
    'read_only' => 'ワークスペースは現在読み取り専用のため、シフト表の変更は一時停止されています。',
];
