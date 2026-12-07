<?php

// app/Http/Controllers/Operator/ScheduleController.php — the team schedule's writes and the roster PDF.

return [
    'shift_updated' => 'Shift updated.',
    'shift_moved' => 'Shift moved.',
    // a bulk "Add shift" (several people × several days): what the save did, one sentence each — :count is a number of shifts
    'bulk_added' => '{1} :count shift added.|[0,*] :count shifts added.',
    'bulk_changed' => '{1} :count existing shift changed.|[0,*] :count existing shifts changed.',
    'bulk_unchanged' => '{1} :count shift was already set that way.|[0,*] :count shifts were already set that way.',
    'bulk_cleared' => '{1} :count shift cleared.|[0,*] :count shifts cleared.',
    'bulk_nothing_to_clear' => 'There were no shifts to clear on those days.',
    // a bulk save refused whole: :count chosen person-days fall on approved leave; each is then listed on its own line
    'bulk_refused' => '{1} Nothing was saved — :count shift would land on approved leave:|[0,*] Nothing was saved — :count shifts would land on approved leave:',
    // one refused pair: :name is a team member, :date a day ("Wed 29 Jul")
    'bulk_conflict_line' => ':name is on approved leave on :date.',
    // the list stops after a dozen lines: :count more are not shown
    'bulk_conflicts_more' => '{1} …and :count more.|[0,*] …and :count more.',
    // the batch bounds: :max days (a range or picked days) and :max shifts (people × days) in one save
    'bulk_days_too_many' => '{1} One save can cover at most :max day — choose fewer days.|[0,*] One save can cover at most :max days — choose fewer days.',
    'bulk_too_large' => '{1} One save can hold at most :max shift — choose fewer people or days.|[0,*] One save can hold at most :max shifts — choose fewer people or days.',
    'bulk_not_on_roster' => 'Someone you chose is not on this team’s roster — choose the team members again.',
    'bulk_choose_both' => 'Choose at least one team member and one day.',
    'time_off_requested' => 'Time-off request submitted.',
    'leave_added' => 'Leave added.',
    'time_off_approved' => 'Time off approved.',
    'time_off_declined' => 'Time off declined.',
    'week_published' => 'Week published — the team has been notified.',
    'open_shift_added' => 'Open shift added.',
    'open_shift_assigned' => 'Open shift assigned.',
    'open_shift_removed' => 'Open shift removed.',
    // the roster PDF's time-off list: the kind when no reason was given, and the request's status
    'pdf_leave_kind' => 'Leave',
    'pdf_status_approved' => 'Approved',
    'pdf_status_pending' => 'Pending',
    'read_only' => 'Your workspace is read-only right now — the roster is paused.',
];
