<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operator;

use App\Exceptions\Schedule\ScheduleException;
use App\Exceptions\Schedule\ShiftBatchConflictException;
use App\Exceptions\Schedule\ShiftBatchTooLargeException;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\OpenShift;
use App\Models\Property;
use App\Models\SchedulePublication;
use App\Models\User;
use App\Notifications\Operator\SchedulePublishedNotification;
use App\Services\LeaveService;
use App\Services\PdfService;
use App\Services\ShiftRosterService;
use App\Support\Branding\PropertyBrand;
use App\Support\Events\AuditEventRecorder;
use App\Support\I18n\LocalDate;
use App\Support\Operator\OperatorWorkspace;
use App\Support\Property\PropertyContext;
use App\Support\Schedule\RosterWeek;
use App\Support\Schedule\ShiftBatchResult;
use App\Support\Schedule\ShiftType;
use App\Support\Schedule\StaffDepartment;
use App\Support\Schedule\StaffRoster;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Team Schedule WRITES + the schedule PDF (Phase 7d). Shift assign + the time-off GRANT/APPROVE/DENY are
 * manager-gated (`can:schedule.manage`, invariant #30); requesting OWN time off is broad (`can:schedule.view`,
 * self-only). Writes are real POSTs (NOT Livewire actions) so the /app tenant + property middleware runs and a
 * shift lands on the SELECTED property ({@see PropertyContext::id()}, never `->first()`).
 *
 * 🔒 SELF-APPROVAL is impossible ({@see LeaveService}): a manager can't approve/deny a request that is for
 * themselves, nor grant their own leave. 🪤 REAL CONFLICT: assigning a working shift on an approved-leave day
 * is refused ({@see ShiftRosterService}). 🪤 REAL STAFF: a submitted `user_id` is re-validated against
 * {@see StaffRoster}.
 */
class ScheduleController extends Controller
{
    /** The most refused pairs a bulk refusal lists by name before "…and N more". */
    private const CONFLICT_LINES = 12;

    public function __construct(
        private readonly ShiftRosterService $roster,
        private readonly LeaveService $leave,
    ) {}

    // ── SHIFTS ──────────────────────────────────────────────────────────────────────────────────────

    public function assign(Request $request, StaffRoster $staffRoster): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $property = $this->currentProperty();

        $validated = $request->validate([
            'user_id' => ['required', 'string', Rule::in($staffRoster->staffIds())],
            'date' => ['required', 'date'],
            'shift_type' => ['required', Rule::in(ShiftType::ALL)],
        ]);

        $staff = User::query()->findOrFail($validated['user_id']);
        $date = CarbonImmutable::parse((string) $validated['date']);

        try {
            $this->roster->assign($property, $staff, $date, (string) $validated['shift_type']);
        } catch (ScheduleException $e) {
            return $this->back($request)->with('schedule_error', $e->getMessage());
        }

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.shift_updated'));
    }

    /**
     * BULK add (2026-12-07, the founder's multi-select "Add shift"): one shift type for several team members on several
     * days — picked one by one, or a continuous range — in ONE operation through {@see ShiftRosterService::assignMany()}
     * (composed from the single add, all-or-nothing, bounded there). Same gate as the single add (`schedule.manage` on the
     * route + the read-only guard), the same real-staff guard (every id re-validated against {@see StaffRoster}), the same
     * property ({@see PropertyContext}). On a refusal the dialog re-opens with the choices as they were and every conflict
     * in words; on success the manager lands on the week the shifts are in.
     */
    public function assignBulk(Request $request, StaffRoster $staffRoster): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $property = $this->currentProperty();
        $maxDays = ShiftRosterService::MAX_DAYS;
        $maxShifts = ShiftRosterService::MAX_SHIFTS;
        $tooManyDays = trans_choice('php/http/controllers/operator/schedule_controller.bulk_days_too_many', $maxDays, ['max' => $maxDays]);
        $tooLarge = trans_choice('php/http/controllers/operator/schedule_controller.bulk_too_large', $maxShifts, ['max' => $maxShifts]);
        $chooseBoth = __('php/http/controllers/operator/schedule_controller.bulk_choose_both');

        // A refusal goes back to the roster week the dialog was opened on (never "the previous URL", which a browser
        // that sends no Referer would turn into the home page), with the choices kept so the dialog re-opens as it was.
        $validator = Validator::make($request->all(), [
            'user_ids' => ['required', 'array', 'min:1', 'max:'.$maxShifts],
            'user_ids.*' => ['required', 'string', Rule::in($staffRoster->staffIds())],
            'day_mode' => ['required', Rule::in(['pick', 'range'])],
            'dates' => ['exclude_unless:day_mode,pick', 'required', 'array', 'min:1', 'max:'.$maxDays],
            'dates.*' => ['exclude_unless:day_mode,pick', 'required', 'date_format:Y-m-d'],
            'from' => ['exclude_unless:day_mode,range', 'required', 'date_format:Y-m-d'],
            'to' => ['exclude_unless:day_mode,range', 'required', 'date_format:Y-m-d'],
            'shift_type' => ['required', Rule::in(ShiftType::ALL)],
        ], [
            'dates.max' => $tooManyDays,
            'user_ids.max' => $tooLarge,
            'user_ids.*.in' => __('php/http/controllers/operator/schedule_controller.bulk_not_on_roster'),
            'user_ids.required' => $chooseBoth,
            'dates.required' => $chooseBoth,
            'from.required' => $chooseBoth,
            'to.required' => $chooseBoth,
        ]);
        if ($validator->fails()) {
            return $this->back($request)->withErrors($validator)->withInput();
        }
        $validated = $validator->validated();

        if ($validated['day_mode'] === 'range') {
            // A range typed backwards is read the right way round (as time off is — LeaveService::orderedDates).
            $ends = [CarbonImmutable::parse((string) $validated['from']), CarbonImmutable::parse((string) $validated['to'])];
            [$from, $to] = $ends[0]->lte($ends[1]) ? $ends : [$ends[1], $ends[0]];
            if ($from->diffInDays($to) + 1 > $maxDays) {
                return $this->back($request)->withErrors(['to' => $tooManyDays])->withInput();
            }
            $dates = [];
            for ($d = $from; $d->lte($to); $d = $d->addDay()) {
                $dates[] = $d;
            }
        } else {
            $dates = array_map(fn ($d): CarbonImmutable => CarbonImmutable::parse((string) $d), array_values((array) $validated['dates']));
        }

        $ids = array_values(array_unique(array_map('strval', (array) $validated['user_ids'])));
        $staff = User::query()->whereIn('id', $ids)->orderBy('name')->get()->all();

        // ⚠️ Every refusal the batch can give is one of these two, worded here in the reader's language — a leave clash found
        //    mid-batch included (the service re-throws assign()'s own refusal as the batch's conflict, 2026-12-08). There is
        //    deliberately no catch-all passing a service's English message on to the dialog.
        try {
            $result = $this->roster->assignMany($property, $staff, $dates, (string) $validated['shift_type']);
        } catch (ShiftBatchConflictException $e) {
            return $this->back($request)->withInput()
                ->with('schedule_bulk_error', trans_choice('php/http/controllers/operator/schedule_controller.bulk_refused', count($e->conflicts), ['count' => count($e->conflicts)]))
                ->with('schedule_bulk_conflicts', $this->conflictLines($e->conflicts));
        } catch (ShiftBatchTooLargeException) {
            return $this->back($request)->withInput()->with('schedule_bulk_error', $tooLarge);
        }

        // Land on the week the shifts are in: stay when the batch touches the week on screen, otherwise its first week.
        $week = (int) $request->input('week', '0');
        $weeks = array_map(fn (string $d): int => RosterWeek::offsetFor($property, $d), $result->dates);
        $target = in_array($week, $weeks, true) ? $week : $weeks[0];

        $lines = $this->bulkSavedLines($result);

        return $this->back($request, $target)
            ->with('schedule_status', array_shift($lines))
            ->with('schedule_status_more', $lines);
    }

    /**
     * GATE 9.1 — MOVE / SWAP a shift by drag-and-drop. Both staff ids are re-validated against the real roster;
     * both dates are the grid's SERVER-rendered cell strings (never a client `toISOString()`). The move goes
     * through {@see ShiftRosterService::moveShift} (atomic, leave-guarded). `schedule.manage`-gated + read-only.
     */
    public function moveShift(Request $request, StaffRoster $staffRoster): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $property = $this->currentProperty();

        $validated = $request->validate([
            'from_user' => ['required', 'string', Rule::in($staffRoster->staffIds())],
            'to_user' => ['required', 'string', Rule::in($staffRoster->staffIds())],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $fromStaff = User::query()->findOrFail($validated['from_user']);
        $toStaff = User::query()->findOrFail($validated['to_user']);

        try {
            $this->roster->moveShift(
                $property,
                $fromStaff,
                CarbonImmutable::parse((string) $validated['from_date']),
                $toStaff,
                CarbonImmutable::parse((string) $validated['to_date']),
            );
        } catch (ScheduleException $e) {
            return $this->back($request)->with('schedule_error', $e->getMessage());
        }

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.shift_moved'));
    }

    // ── TIME OFF ────────────────────────────────────────────────────────────────────────────────────

    /** The acting staff member requests THEIR OWN time off (pending). Self-only — never someone else's. */
    public function requestTimeOff(Request $request): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        /** @var User $staff */
        $staff = $request->user();
        $this->leave->request($staff, (string) $validated['start_date'], (string) $validated['end_date'], $validated['reason'] ?? null);

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.time_off_requested'));
    }

    /** A manager grants approved leave directly to a staff member (never themselves — self-grant is refused). */
    public function grantLeave(Request $request, StaffRoster $staffRoster): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $validated = $request->validate([
            'user_id' => ['required', 'string', Rule::in($staffRoster->staffIds())],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        /** @var User $manager */
        $manager = $request->user();
        $staff = User::query()->findOrFail($validated['user_id']);

        try {
            $this->leave->grant($staff, $manager, (string) $validated['start_date'], (string) $validated['end_date'], $validated['reason'] ?? null);
        } catch (ScheduleException $e) {
            return $this->back($request)->with('schedule_error', $e->getMessage());
        }

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.leave_added'));
    }

    public function approveLeave(Request $request, string $leave): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $row = LeaveRequest::query()->whereKey($leave)->firstOrFail();   // tenant-scoped → cross-org 404

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->leave->approve($row, $actor);
        } catch (ScheduleException $e) {
            return $this->back($request)->with('schedule_error', $e->getMessage());
        }

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.time_off_approved'));
    }

    public function denyLeave(Request $request, string $leave): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $row = LeaveRequest::query()->whereKey($leave)->firstOrFail();

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->leave->deny($row, $actor);
        } catch (ScheduleException $e) {
            return $this->back($request)->with('schedule_error', $e->getMessage());
        }

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.time_off_declined'));
    }

    // ── PUBLISH WEEK (minimal-real: finalize + notify; edits stay live) ───────────────────────────────

    public function publishWeek(Request $request, AuditEventRecorder $audit): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $property = $this->currentProperty();
        $week = (int) $request->input('week', '0');
        $dept = StaffDepartment::isFilter((string) $request->input('dept', 'all')) ? (string) $request->input('dept', 'all') : 'all';
        $roster = RosterWeek::build($property, $week, $dept);
        $weekStart = (string) ($roster->days[0]['date'] ?? CarbonImmutable::today()->startOfWeek()->toDateString());

        $publication = SchedulePublication::updateOrCreate(
            ['property_id' => $property->id, 'week_starts_on' => $weekStart],
            ['published_at' => now(), 'published_by' => $request->user()?->getKey()],
        );
        $audit->record('schedule.published', $publication, null, ['week_starts_on' => $weekStart]);

        // Notify each rostered staff member (real FeedNotification; edits stay live afterwards).
        $label = CarbonImmutable::parse($weekStart)->translatedFormat(LocalDate::pattern('j M'));
        foreach ($roster->rows as $row) {
            User::query()->find($row['staff']['id'])?->notify(new SchedulePublishedNotification($property->name, $label));
        }

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.week_published'));
    }

    // ── OPEN SHIFTS (unassigned slots; fill = create a real Shift + delete the open row) ──────────────

    public function createOpenShift(Request $request, AuditEventRecorder $audit): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $property = $this->currentProperty();
        $validated = $request->validate([
            'date' => ['required', 'date'],
            'shift_type' => ['required', Rule::in(['early', 'day', 'late'])],
            'department' => ['nullable', 'string', 'max:40'],
        ]);

        $open = OpenShift::create([
            'property_id' => $property->id,
            'date' => CarbonImmutable::parse((string) $validated['date'])->toDateString(),
            'shift_type' => (string) $validated['shift_type'],
            'department' => $validated['department'] ?? null,
            'created_by' => $request->user()?->getKey(),
        ]);
        $audit->record('schedule.open_shift_created', $open, null, ['date' => $open->date->toDateString(), 'shift_type' => $open->shift_type]);

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.open_shift_added'));
    }

    /** Assign an open shift to a staff member — creates a REAL Shift through the certified service, then removes the open slot. */
    public function fillOpenShift(Request $request, string $openShift, StaffRoster $staffRoster, AuditEventRecorder $audit): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $property = $this->currentProperty();
        $validated = $request->validate(['user_id' => ['required', 'string', Rule::in($staffRoster->staffIds())]]);
        // Scope to the SELECTED property (not just the org): filling an open shift creates a real Shift on
        // `$property`, so the open row MUST belong to that property — otherwise a stale/crafted post could move a
        // shift onto the wrong property. A cross-property id 404s, matching how `openShiftsFor()` reads.
        $open = OpenShift::query()->where('property_id', $property->id)->findOrFail($openShift);
        $staff = User::query()->findOrFail($validated['user_id']);

        try {
            DB::transaction(function () use ($property, $staff, $open, $audit): void {
                $this->roster->assign($property, $staff, CarbonImmutable::parse($open->date->toDateString()), (string) $open->shift_type);
                $audit->record('schedule.open_shift_filled', $open, null, ['user_id' => (string) $staff->getKey()]);
                $open->delete();
            });
        } catch (ScheduleException $e) {
            return $this->back($request)->with('schedule_error', $e->getMessage());
        }

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.open_shift_assigned'));
    }

    public function removeOpenShift(Request $request, string $openShift, AuditEventRecorder $audit): RedirectResponse
    {
        if ($readOnly = $this->guardReadOnly($request)) {
            return $readOnly;
        }

        $property = $this->currentProperty();
        $open = OpenShift::query()->where('property_id', $property->id)->findOrFail($openShift);
        $open->delete();
        $audit->record('schedule.open_shift_removed', null, ['open_shift_id' => $openShift], null);

        return $this->back($request)->with('schedule_status', __('php/http/controllers/operator/schedule_controller.open_shift_removed'));
    }

    // ── PDF ─────────────────────────────────────────────────────────────────────────────────────────

    /** The week's roster as a PDF — the REAL shifts/staff/leave for the SELECTED property (reconciles to the grid). */
    public function pdf(Request $request, PdfService $pdf): Response
    {
        $property = $this->currentProperty();
        $week = (int) $request->query('week', '0');
        $dept = (string) $request->query('dept', 'all');
        $dept = StaffDepartment::isFilter($dept) ? $dept : 'all';

        $roster = RosterWeek::build($property, $week, $dept);

        // #102 — the time-off list (real LeaveRequest rows for this rota's staff overlapping the week).
        $staffIds = array_map(fn (array $row): string => (string) $row['staff']['id'], $roster->rows);
        $days = $roster->days;
        $weekStart = $days[0]['date'] ?? CarbonImmutable::today()->toDateString();
        $lastDay = end($days);
        $weekEnd = is_array($lastDay) ? ($lastDay['date'] ?? $weekStart) : $weekStart;
        $timeOff = LeaveRequest::query()
            ->whereIn('user_id', $staffIds)
            ->whereIn('status', ['approved', 'pending'])
            ->whereDate('end_date', '>=', $weekStart)
            ->whereDate('start_date', '<=', $weekEnd)
            ->with('user:id,name')
            ->orderBy('start_date')
            ->get()
            ->map(fn (LeaveRequest $l): array => [
                'name' => (string) ($l->user->name ?? '—'),
                'kind' => ucfirst((string) ($l->reason ?: __('php/http/controllers/operator/schedule_controller.pdf_leave_kind'))),
                'days' => $l->rangeLabel(),
                'status' => match ((string) $l->status) {
                    'approved' => __('php/http/controllers/operator/schedule_controller.pdf_status_approved'),
                    'pending' => __('php/http/controllers/operator/schedule_controller.pdf_status_pending'),
                    default => ucfirst((string) $l->status),
                },
            ])->all();

        return $pdf->download('pdfs.operator-schedule', [
            'property' => $property,
            'roster' => $roster,
            'deptLabel' => StaffDepartment::label($dept),
            'brand' => PropertyBrand::for($property),
            'timeOff' => $timeOff,
            // The REAL production time, in the PROPERTY's timezone (store UTC, show property-local) — a
            // printed rota needs to say how old it is. Presentation only; nothing derives from it.
            'generatedAt' => CarbonImmutable::now($property->timezone ?: config('app.timezone'))->translatedFormat(LocalDate::pattern('D j M Y · H:i')),
        ], 'schedule-'.$property->getKey().'-week-'.$week.'.pdf');
    }

    // ── helpers ─────────────────────────────────────────────────────────────────────────────────────

    /** The SELECTED property (context set by the /app middleware) — never `->first()`, never a request id. */
    private function currentProperty(): Property
    {
        return Property::query()->findOrFail(app(PropertyContext::class)->id());
    }

    /**
     * What a bulk save did, one whole sentence each (never glued): the shifts added first — the founder's "how many were
     * added" — then any existing ones changed, already set, or cleared.
     *
     * @return non-empty-list<string>
     */
    private function bulkSavedLines(ShiftBatchResult $result): array
    {
        // ⚠️ Each key written out whole: the translation tools (lang:todo, the export) find a key by its literal text, so a
        //    key built from a prefix reads to them as unused — and would never reach a translator.
        $said = [
            [$result->added, fn (int $n): string => trans_choice('php/http/controllers/operator/schedule_controller.bulk_added', $n, ['count' => $n])],
            [$result->changed, fn (int $n): string => trans_choice('php/http/controllers/operator/schedule_controller.bulk_changed', $n, ['count' => $n])],
            [$result->unchanged, fn (int $n): string => trans_choice('php/http/controllers/operator/schedule_controller.bulk_unchanged', $n, ['count' => $n])],
            [$result->cleared, fn (int $n): string => trans_choice('php/http/controllers/operator/schedule_controller.bulk_cleared', $n, ['count' => $n])],
        ];
        $lines = [];
        foreach ($said as [$count, $sentence]) {
            if ($count > 0) {
                $lines[] = $sentence($count);
            }
        }

        return $lines !== [] ? $lines : [__('php/http/controllers/operator/schedule_controller.bulk_nothing_to_clear')];
    }

    /**
     * Each refused pair in words — who, and which day (in the reader's date language) — in date order, at most
     * {@see self::CONFLICT_LINES} lines and then how many more.
     *
     * @param  list<array{user_id: string, name: string, date: string}>  $conflicts
     * @return list<string>
     */
    private function conflictLines(array $conflicts): array
    {
        usort($conflicts, fn (array $a, array $b): int => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);

        $lines = array_map(fn (array $c): string => __('php/http/controllers/operator/schedule_controller.bulk_conflict_line', [
            'name' => $c['name'],
            'date' => CarbonImmutable::parse($c['date'])->translatedFormat(LocalDate::pattern('D j M')),
        ]), array_slice($conflicts, 0, self::CONFLICT_LINES));

        $more = count($conflicts) - self::CONFLICT_LINES;
        if ($more > 0) {
            $lines[] = trans_choice('php/http/controllers/operator/schedule_controller.bulk_conflicts_more', $more, ['count' => $more]);
        }

        return $lines;
    }

    /** Back to the roster, preserving the week + department the user was viewing (or the week given). */
    private function back(Request $request, ?int $week = null): RedirectResponse
    {
        $week ??= (int) $request->input('week', '0');
        $dept = (string) $request->input('dept', 'all');

        return redirect()->route('app.schedule', [
            'week' => $week,
            'dept' => StaffDepartment::isFilter($dept) ? $dept : 'all',
        ]);
    }

    /**
     * #104b GATE 3 — read-only guard (a real gap the audit found: the schedule writes didn't respect the paused
     * workspace though the banner showed, unlike RateActionController/HousekeepingActionController). A paused/
     * lapsed workspace refuses every roster write. Returns a redirect to short-circuit, or null to proceed.
     */
    private function guardReadOnly(Request $request): ?RedirectResponse
    {
        if (app(OperatorWorkspace::class)->isReadOnly()) {
            return $this->back($request)->with('schedule_error', __('php/http/controllers/operator/schedule_controller.read_only'));
        }

        return null;
    }
}
