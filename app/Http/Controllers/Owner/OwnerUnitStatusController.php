<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owner;

use App\Exceptions\Booking\InventoryOversoldException;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Services\OwnerUnitStatusService;
use App\Support\I18n\LocalDate;
use App\Support\Owner\OwnerContext;
use App\Support\Owner\OwnerTeamRole;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * OWNER unit-status write (Wave C · GATE 3) — the owner PAUSES / RESUMES one of their OWN units. OWNER-SCOPED:
 * {@see Unit} is BelongsToOwner, so `findOrFail` under the active OwnerScope 404s a cross-owner/operator-owned
 * unit + fails closed for a non-linked user. CAP_ACTIONS-gated at the route (co-owner only — it changes what's
 * bookable). Controller POSTs only; the service recomputes availability + audits.
 */
class OwnerUnitStatusController extends Controller
{
    public function toggle(Request $request, OwnerUnitStatusService $status, string $unit): RedirectResponse
    {
        $model = Unit::query()->findOrFail($unit);   // owner-scoped
        abort_unless(app(OwnerContext::class)->canOn((string) $model->owner_id, OwnerTeamRole::CAP_ACTIONS), 403);   // 🔒 P1-1 per-owner
        $actorId = (string) $request->user()?->getKey();

        if ($model->is_active !== false) {
            try {
                $status->pause($model, $actorId);
            } catch (InventoryOversoldException $e) {
                // ⚠️ D-VY03 (2026-11-25) — nothing was paused: the property would have more bookings than rooms
                return back()->with('owner_error', trans_choice('php/http/controllers/owner/owner_unit_status_controller.unit_pause_oversells', $e->nights, [
                    'count' => $e->nights,
                    'date' => $e->firstNight !== null ? CarbonImmutable::parse($e->firstNight)->translatedFormat(LocalDate::pattern('j M Y')) : '',
                ]));
            }

            return back()->with('owner_notice', __('php/http/controllers/owner/owner_unit_status_controller.unit_paused'));
        }

        $status->resume($model, $actorId);

        return back()->with('owner_notice', __('php/http/controllers/owner/owner_unit_status_controller.unit_resumed'));
    }
}
