<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Support\Billing\TeamSeats;
use RuntimeException;

/**
 * VY-21 — a staff seat was asked for and the plan has none left ({@see TeamSeats}). The message is the sentence the operator
 * reads: how many seats the plan has, and the way on (Pro, or free a seat). Nothing was written when it is thrown.
 */
class TeamLimitReached extends RuntimeException {}
