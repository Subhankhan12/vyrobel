<?php

declare(strict_types=1);

namespace App\Exceptions\Schedule;

use App\Services\ShiftRosterService;

/**
 * A bulk shift save refused WHOLE (2026-12-07, the founder's multi-select "Add shift"): at least one chosen person is on
 * APPROVED leave on at least one chosen day, so nothing was written. It carries EVERY conflict, not just the first, so the
 * manager can read who and which day in one go and fix the selection. The rule is the single add's own
 * ({@see ShiftRosterService::assign()}: a working shift never lands on approved leave) — the batch only
 * asks it for every pair before writing any.
 *
 * ⚠️ The data is structured (ids, names, Y-m-d dates), never a finished English sentence: the controller words it in the
 * reader's language.
 */
class ShiftBatchConflictException extends ScheduleException
{
    /**
     * @param  list<array{user_id: string, name: string, date: string}>  $conflicts
     */
    public function __construct(public readonly array $conflicts)
    {
        parent::__construct(count($conflicts).' shift(s) in the batch would land on approved leave — nothing was saved.');
    }
}
