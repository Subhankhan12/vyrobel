<?php

declare(strict_types=1);

namespace App\Support\Schedule;

use App\Services\ShiftRosterService;

/**
 * What one bulk shift save did ({@see ShiftRosterService::assignMany()}), counted per person-day against the roster as it
 * stood just before the save — so the success message can say honestly how many shifts were ADDED, how many existing ones
 * were CHANGED to the new type, how many were ALREADY that type, and (for "Off") how many were CLEARED.
 */
final readonly class ShiftBatchResult
{
    /**
     * @param  list<string>  $dates  the batch's days, Y-m-d, ascending
     */
    public function __construct(
        public int $added,
        public int $changed,
        public int $unchanged,
        public int $cleared,
        public array $dates,
    ) {}
}
