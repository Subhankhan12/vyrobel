<?php

declare(strict_types=1);

namespace App\Exceptions\Schedule;

use App\Services\ShiftRosterService;

/**
 * A working shift refused because the staff member is on APPROVED leave that day — the single add's rule
 * ({@see ShiftRosterService::assign()}). It carries WHO and WHICH DAY (2026-12-08, D-SCHEDULE-BULK-NITS), so the bulk save
 * can turn a clash found mid-batch into its own keyed refusal ({@see ShiftBatchConflictException}) instead of passing
 * this sentence to the dialog. The single add shows the message, in the reader's language (2026-12-08: it was English only).
 */
class ShiftOnApprovedLeaveException extends ScheduleException
{
    public function __construct(
        public readonly string $userId,
        public readonly string $name,
        public readonly string $date,
    ) {
        parent::__construct(__('php/services/shift_roster_service.on_approved_leave', ['name' => $name]));
    }
}
