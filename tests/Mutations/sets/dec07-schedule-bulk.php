<?php

declare(strict_types=1);

// 2026-12-07 — the founder's multi-select "Add shift" (several team members × several days, one save): the service's
// all-or-nothing leave rule, its bound and its one transaction; the controller's roster check, range and landing week; the
// route's manager gate; the dialog's refusal and its form. Every one must turn tests/Feature/OperatorScheduleBulkTest red.

return [
    [
        'id' => 'SCHED-BULK-M1',
        'name' => 'The batch no longer asks the leave question of every pair before writing',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => 'if ($this->leave->isOnApprovedLeave((string) $id, $day)) {',
        'new' => 'if (false) {',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'refuses the whole batch when any shift']],
    ],
    [
        'id' => 'SCHED-BULK-M2',
        'name' => 'A refusal names only the first conflict',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => '$conflicts[] = [\'user_id\' => (string) $id, \'name\' => (string) $user->name, \'date\' => $day];',
        'new' => 'throw new ShiftBatchConflictException([[\'user_id\' => (string) $id, \'name\' => (string) $user->name, \'date\' => $day]]);',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'refuses the whole batch when any shift']],
    ],
    [
        'id' => 'SCHED-BULK-M3',
        'name' => 'The writes leave their one transaction (a mid-batch refusal keeps half a batch)',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => 'return DB::transaction(function () use ($property, $people, $dayList, $type): ShiftBatchResult {',
        'new' => 'return call_user_func(function () use ($property, $people, $dayList, $type): ShiftBatchResult {',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'refuses as a unit in the service, even mid-batch']],
    ],
    [
        'id' => 'SCHED-BULK-M4',
        'name' => 'The service bound is gone (200 shifts, 31 days)',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => 'if (count($dayList) > self::MAX_DAYS || count($people) * count($dayList) > self::MAX_SHIFTS) {',
        'new' => 'if (false) {',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'refuses a batch over the bounds']],
    ],
    [
        'id' => 'SCHED-BULK-M5',
        'name' => 'The batch writes to a property of its own choosing, not the selected one',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => '$this->assign($property, $user, $date, $type);',
        'new' => '$this->assign(Property::query()->orderBy(\'name\')->firstOrFail(), $user, $date, $type);',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'writes only to the selected property']],
    ],
    [
        'id' => 'SCHED-BULK-M6',
        'name' => 'An existing shift of the same type is counted as changed',
        'file' => 'app/Services/ShiftRosterService.php',
        'old' => '} elseif ($was === $type) {',
        'new' => '} elseif ($was !== $type) {',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'replaces existing shifts like the single add']],
    ],
    [
        'id' => 'SCHED-BULK-M7',
        'name' => 'A team member is no longer checked against the real roster',
        'file' => 'app/Http/Controllers/Operator/ScheduleController.php',
        'old' => '\'user_ids.*\' => [\'required\', \'string\', Rule::in($staffRoster->staffIds())],',
        'new' => '\'user_ids.*\' => [\'required\', \'string\'],',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'refuses a team member who is not on']],
    ],
    [
        'id' => 'SCHED-BULK-M8',
        'name' => 'A range loses its last day',
        'file' => 'app/Http/Controllers/Operator/ScheduleController.php',
        'old' => 'for ($d = $from; $d->lte($to); $d = $d->addDay()) {',
        'new' => 'for ($d = $from; $d->lt($to); $d = $d->addDay()) {',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'saves a continuous date range']],
    ],
    [
        'id' => 'SCHED-BULK-M9',
        'name' => 'A range over 31 days is no longer refused on its own field',
        'file' => 'app/Http/Controllers/Operator/ScheduleController.php',
        'old' => 'if ($from->diffInDays($to) + 1 > $maxDays) {',
        'new' => 'if (false) {',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'refuses a batch over the bounds']],
    ],
    [
        'id' => 'SCHED-BULK-M10',
        'name' => 'The manager stays on the week they posted from, not the week the shifts landed in',
        'file' => 'app/Http/Controllers/Operator/ScheduleController.php',
        'old' => '$target = in_array($week, $weeks, true) ? $week : $weeks[0];',
        'new' => '$target = $week;',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'saves a continuous date range']],
    ],
    [
        'id' => 'SCHED-BULK-M11',
        'name' => 'The success message stops saying how many shifts were added',
        'file' => 'app/Http/Controllers/Operator/ScheduleController.php',
        'old' => '->with(\'schedule_status\', array_shift($lines))',
        'new' => '->with(\'schedule_status\', __(\'php/http/controllers/operator/schedule_controller.shift_updated\'))',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'saves every chosen team member']],
    ],
    [
        'id' => 'SCHED-BULK-M12',
        'name' => 'The bulk route loses its manager gate',
        'file' => 'routes/web.php',
        'old' => 'Route::post(\'/schedule/shifts\', [ScheduleController::class, \'assignBulk\'])->middleware(\'can:schedule.manage\')->name(\'schedule.assign.bulk\');',
        'new' => 'Route::post(\'/schedule/shifts\', [ScheduleController::class, \'assignBulk\'])->name(\'schedule.assign.bulk\');',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'is manager-only']],
    ],
    [
        'id' => 'SCHED-BULK-M13',
        'name' => 'The dialog no longer shows why a save was refused',
        'file' => 'resources/views/livewire/operator/schedule.blade.php',
        'old' => '@if (old(\'day_mode\') !== null && (session(\'schedule_bulk_error\') || $errors->any()))',
        'new' => '@if (false)',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'refuses the whole batch when any shift']],
    ],
    [
        'id' => 'SCHED-BULK-M14',
        'name' => 'The dialog posts to the one-shift route again',
        'file' => 'resources/views/livewire/operator/schedule.blade.php',
        'old' => 'action="{{ route(\'app.schedule.assign.bulk\') }}"',
        'new' => 'action="{{ route(\'app.schedule.assign\') }}"',
        'tests' => [['file' => 'tests/Feature/OperatorScheduleBulkTest.php', 'filter' => 'shows the new shifts on the grid']],
    ],
];
