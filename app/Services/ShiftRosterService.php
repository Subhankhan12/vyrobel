<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\Schedule\ScheduleException;
use App\Exceptions\Schedule\ShiftBatchConflictException;
use App\Exceptions\Schedule\ShiftBatchTooLargeException;
use App\Exceptions\Schedule\ShiftOnApprovedLeaveException;
use App\Models\Property;
use App\Models\Shift;
use App\Models\User;
use App\Support\Events\AuditEventRecorder;
use App\Support\Schedule\ShiftBatchResult;
use App\Support\Schedule\ShiftType;
use App\Support\Schedule\StaffRoster;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * THE single write path for the staff shift roster (Phase 7d · Team Schedule · SG1). Every shift assign/clear
 * goes through here, so the property + tenant scoping and the real-staff guard live in ONE place.
 *
 * 🔒 SCOPING: a shift is stamped with the PROPERTY passed in (resolved by the caller through `PropertyContext`,
 * never a request id) and the active org (auto-filled by BelongsToOrganization). So a shift always lands on the
 * SELECTED property and can never be cross-org. 🪤 REAL STAFF: the caller resolves a real {@see User} (validated
 * against {@see StaffRoster}) — this never invents a person.
 */
class ShiftRosterService
{
    /** The most days one bulk save may cover (a range or picked days) — a month. */
    public const MAX_DAYS = 31;

    /** The most person-days one bulk save may write — people × days. */
    public const MAX_SHIFTS = 200;

    public function __construct(
        private readonly AuditEventRecorder $audit,
        private readonly LeaveService $leave,
    ) {}

    /**
     * Set a staff member's shift for a date on a property. A WORKING type upserts the shift; `off` clears it
     * (an off day is the absence of a working shift). Returns the shift, or null when cleared.
     */
    public function assign(Property $property, User $staff, CarbonInterface $date, string $type): ?Shift
    {
        if (! ShiftType::isValid($type)) {
            throw new RuntimeException("Unknown shift type [{$type}].");
        }

        $dateString = $date->toDateString();

        // 🪤 REAL CONFLICT — a working shift can't land on a day the staff member is on APPROVED leave (a
        // computed check against the real leave record, never a fabricated warning). Clearing (`off`) is fine.
        if (ShiftType::isWorking($type) && $this->leave->isOnApprovedLeave((string) $staff->getKey(), $dateString)) {
            throw new ShiftOnApprovedLeaveException((string) $staff->getKey(), (string) $staff->name, $dateString);
        }

        $existing = Shift::query()
            ->where('property_id', $property->getKey())
            ->where('user_id', $staff->getKey())
            ->whereDate('date', $dateString)
            ->first();

        // `off` = no working shift → clear any existing row.
        if ($type === ShiftType::OFF) {
            if ($existing !== null) {
                $existing->delete();
                $this->audit->record('schedule.shift.cleared', $existing, ['shift_type' => $existing->shift_type], null);
            }

            return null;
        }

        if ($existing !== null) {
            // Already that shift: nothing changes, so nothing is written or audited (2026-12-08, D-SCHEDULE-BULK-NITS — a
            // bulk save over a filled week wrote an audit row per untouched cell). An audit row records a real change only.
            if ((string) $existing->shift_type === $type) {
                return $existing;
            }
            $before = ['shift_type' => $existing->shift_type];
            $existing->update(['shift_type' => $type]);
            $this->audit->record('schedule.shift.assigned', $existing, $before, ['shift_type' => $type]);

            return $existing;
        }

        $shift = Shift::create([
            'property_id' => $property->getKey(),
            'user_id' => $staff->getKey(),
            'date' => $dateString,
            'shift_type' => $type,
            'created_by' => auth()->id(),
        ]);
        $this->audit->record('schedule.shift.assigned', $shift, null, ['shift_type' => $type]);

        return $shift;
    }

    /**
     * BULK add (2026-12-07, the founder's multi-select "Add shift"): the same shift type for EVERY chosen staff member on
     * EVERY chosen day, in ONE operation. Composed entirely from {@see assign()} — exactly as {@see moveShift()} is — so the
     * approved-leave rule, the property/tenant stamping, the upsert-over-an-existing-shift and the per-shift audit row are
     * the single add's own, never re-implemented.
     *
     * ⚠️ ALL OR NOTHING, and the conflict rule is the single add's: a WORKING shift never lands on approved leave. The batch
     *    asks that same question ({@see LeaveService::isOnApprovedLeave()}) for EVERY pair BEFORE writing any, and refuses
     *    the whole batch with every conflict listed ({@see ShiftBatchConflictException}). The writes then run in ONE
     *    transaction, so a conflict that appears mid-batch (assign() still checks each pair) rolls everything back too —
     *    and is refused as the batch's own conflict, naming that pair (never assign()'s English sentence).
     *    An existing shift on a chosen day is not a conflict — the single add replaces it, and so does this (counted as
     *    "changed" in the result). `off` clears, as it does for one cell.
     *
     * ⚠️ BOUNDED HERE, so every caller meets it: at most {@see MAX_DAYS} days and {@see MAX_SHIFTS} person-days
     *    ({@see ShiftBatchTooLargeException}). Duplicate people or days count once.
     *
     * @param  list<User>  $staff  real roster staff, resolved and validated by the caller ({@see StaffRoster})
     * @param  list<CarbonInterface>  $dates
     */
    public function assignMany(Property $property, array $staff, array $dates, string $type): ShiftBatchResult
    {
        if (! ShiftType::isValid($type)) {
            throw new RuntimeException("Unknown shift type [{$type}].");
        }

        /** @var array<string, User> $people */
        $people = [];
        foreach ($staff as $user) {
            $people[(string) $user->getKey()] = $user;
        }
        /** @var array<string, true> $days */
        $days = [];
        foreach ($dates as $date) {
            $days[$date->toDateString()] = true;
        }
        ksort($days);
        $dayList = array_map('strval', array_keys($days));

        if ($people === [] || $dayList === []) {
            throw new InvalidArgumentException('A bulk shift save needs at least one staff member and one day.');
        }
        if (count($dayList) > self::MAX_DAYS || count($people) * count($dayList) > self::MAX_SHIFTS) {
            throw new ShiftBatchTooLargeException(count($people).' × '.count($dayList).' is over the batch bound.');
        }

        // 🪤 REAL CONFLICT, every pair, before any write — the single add's own leave question, asked of the whole batch.
        if (ShiftType::isWorking($type)) {
            $conflicts = [];
            foreach ($dayList as $day) {
                foreach ($people as $id => $user) {
                    if ($this->leave->isOnApprovedLeave((string) $id, $day)) {
                        $conflicts[] = ['user_id' => (string) $id, 'name' => (string) $user->name, 'date' => $day];
                    }
                }
            }
            if ($conflicts !== []) {
                throw new ShiftBatchConflictException($conflicts);
            }
        }

        return DB::transaction(function () use ($property, $people, $dayList, $type): ShiftBatchResult {
            // The roster as it stands, read once — only to COUNT what the save does (added / changed / already set /
            // cleared). The writes below are assign()'s alone.
            $before = [];
            Shift::query()
                ->where('property_id', $property->getKey())
                ->whereIn('user_id', array_map('strval', array_keys($people)))
                ->whereBetween('date', [$dayList[0], $dayList[count($dayList) - 1]])
                ->get()
                ->each(function (Shift $s) use (&$before): void {
                    $before[$s->user_id.'|'.$s->date->toDateString()] = (string) $s->shift_type;
                });

            $added = $changed = $unchanged = $cleared = 0;
            foreach ($dayList as $day) {
                $date = CarbonImmutable::parse($day);
                foreach ($people as $id => $user) {
                    $was = $before[$id.'|'.$day] ?? null;
                    try {
                        $this->assign($property, $user, $date, $type);
                    } catch (ShiftOnApprovedLeaveException $e) {
                        // Leave approved between the check above and this write: assign()'s own refusal. Re-thrown as the
                        // batch's refusal, so the caller words it like the check's (never assign()'s English sentence), and
                        // the transaction takes every earlier write back.
                        throw new ShiftBatchConflictException([['user_id' => $e->userId, 'name' => $e->name, 'date' => $e->date]]);
                    }

                    if ($type === ShiftType::OFF) {
                        $cleared += $was !== null && ShiftType::isWorking($was) ? 1 : 0;
                    } elseif ($was === null || ! ShiftType::isWorking($was)) {
                        $added++;
                    } elseif ($was === $type) {
                        $unchanged++;
                    } else {
                        $changed++;
                    }
                }
            }

            return new ShiftBatchResult($added, $changed, $unchanged, $cleared, $dayList);
        });
    }

    /**
     * MOVE or SWAP a shift by drag-and-drop (GATE 9.1). The source cell MUST hold a REAL working shift; the target
     * cell may be empty (a plain MOVE — source becomes off) or hold its OWN working shift (a SWAP — the two cells
     * exchange types). Composed entirely from {@see assign} so the approved-leave guard, the property/tenant
     * scoping and the audit trail are inherited (never re-implemented), inside ONE transaction so a half-move can
     * never persist.
     *
     * ⚠️ `$fromDate`/`$toDate` are the SERVER-rendered cell date strings the drag handed back (never a client
     * `toISOString()`), so there is no timezone day-roll. A drop on the same cell is a no-op. If the landing cell
     * is on approved leave the composed assign throws {@see ScheduleException} and the whole move rolls back.
     */
    public function moveShift(Property $property, User $fromStaff, CarbonInterface $fromDate, User $toStaff, CarbonInterface $toDate): void
    {
        $fromDateString = $fromDate->toDateString();
        $toDateString = $toDate->toDateString();

        if ((string) $fromStaff->getKey() === (string) $toStaff->getKey() && $fromDateString === $toDateString) {
            return;   // dropped on itself
        }

        $source = Shift::query()
            ->where('property_id', $property->getKey())
            ->where('user_id', $fromStaff->getKey())
            ->whereDate('date', $fromDateString)
            ->first();

        if ($source === null || ! ShiftType::isWorking((string) $source->shift_type)) {
            throw new ScheduleException('There is no shift to move from that day.');
        }
        $sourceType = (string) $source->shift_type;

        // The target's own working type, if any — the source will take it back (a swap). An empty/off target means
        // the source is cleared to off (a plain move).
        $target = Shift::query()
            ->where('property_id', $property->getKey())
            ->where('user_id', $toStaff->getKey())
            ->whereDate('date', $toDateString)
            ->first();
        $targetType = $target !== null && ShiftType::isWorking((string) $target->shift_type)
            ? (string) $target->shift_type
            : ShiftType::OFF;

        // A CONFLICTED source (a working shift already sitting on the staffer's approved-leave day) can be MOVED to
        // a free day to CLEAR the conflict — but it can't be SWAPPED onto another working day, since the swap-back
        // would just re-place a working shift onto the same leave day. Refuse that one gesture with a clear message
        // (rather than let the composed assign() throw the generic leave error, which would name the wrong day).
        if ($targetType !== ShiftType::OFF && $this->leave->isOnApprovedLeave((string) $fromStaff->getKey(), $fromDateString)) {
            throw new ScheduleException('That shift is on an approved-leave day — move it to a free day to clear it, don’t swap it.');
        }

        DB::transaction(function () use ($property, $fromStaff, $fromDate, $toStaff, $toDate, $sourceType, $targetType): void {
            $this->assign($property, $toStaff, $toDate, $sourceType);       // landing takes the moved shift (guard runs here)
            $this->assign($property, $fromStaff, $fromDate, $targetType);   // source takes the target's type, or clears
        });
    }
}
