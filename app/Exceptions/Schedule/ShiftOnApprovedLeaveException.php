<?php

declare(strict_types=1);

namespace App\Exceptions\Schedule;

use App\Services\ShiftRosterService;

/**
 * A working shift refused because the staff member is on APPROVED leave that day — the single add's rule
 * ({@see ShiftRosterService::assign()}). It carries WHO and WHICH DAY (2026-12-08, D-SCHEDULE-BULK-NITS), so the bulk save
 * can turn a clash found mid-batch into its own keyed refusal ({@see ShiftBatchConflictException}) instead of passing
 * this English sentence to the dialog. The message itself is unchanged: the single add still shows it.
 */
class ShiftOnApprovedLeaveException extends ScheduleException
{
    public function __construct(
        public readonly string $userId,
        public readonly string $name,
        public readonly string $date,
    ) {
        parent::__construct($name.' is on approved leave that day — clear the leave first.');
    }
}
