<?php

declare(strict_types=1);

namespace App\Exceptions\Schedule;

use App\Services\ShiftRosterService;

/**
 * A bulk shift save over the batch bound ({@see ShiftRosterService::MAX_DAYS} days, {@see ShiftRosterService::MAX_SHIFTS}
 * shifts) — refused before anything is read or written. The bound lives in the service, so every caller meets it; the
 * controller words it for the reader.
 */
class ShiftBatchTooLargeException extends ScheduleException {}
