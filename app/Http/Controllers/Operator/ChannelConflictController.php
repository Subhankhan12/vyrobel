<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operator;

use App\Exceptions\Booking\InsufficientAvailabilityException;
use App\Exceptions\Booking\UnitUnavailableException;
use App\Http\Controllers\Controller;
use App\Services\OverbookingConflictService;
use App\Support\Operator\OperatorWorkspace;
use App\Support\Property\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * VY-19 (Release 2 · C) — the two ways to close an overbooking conflict from the Channels page: SEAT the booking in a free unit
 * (the inventory path, {@see OverbookingConflictService::seat()}) or SETTLE it as handled outside Vyrobel. Gated
 * `can:reservations.assign` on the route — the permission that already moves a guest between rooms. The conflict is found inside the
 * person's properties (404 otherwise); a read-only workspace changes nothing.
 */
class ChannelConflictController extends Controller
{
    public function seat(Request $request, OverbookingConflictService $conflicts, string $conflict): RedirectResponse
    {
        if (app(OperatorWorkspace::class)->isReadOnly()) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_conflict_controller.read_only'));
        }
        $model = app(PropertyScope::class)->overbookingConflict($conflict);
        $unitId = (string) $request->validate(['unit_id' => ['required', 'string', 'max:40']])['unit_id'];

        try {
            $conflicts->seat($model, $unitId, $this->actor($request));
        } catch (UnitUnavailableException|InsufficientAvailabilityException|InvalidArgumentException) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_conflict_controller.seat_refused'));
        }

        return $this->back('channels_notice', __('php/http/controllers/operator/channel_conflict_controller.seated'));
    }

    public function settle(Request $request, OverbookingConflictService $conflicts, string $conflict): RedirectResponse
    {
        if (app(OperatorWorkspace::class)->isReadOnly()) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_conflict_controller.read_only'));
        }
        $model = app(PropertyScope::class)->overbookingConflict($conflict);
        $resolution = (string) $request->validate(['resolution' => ['required', Rule::in(OverbookingConflictService::SETTLEMENTS)]])['resolution'];

        try {
            $conflicts->settle($model, $resolution, $this->actor($request));
        } catch (InvalidArgumentException) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_conflict_controller.already_closed'));
        }

        return $this->back('channels_notice', __('php/http/controllers/operator/channel_conflict_controller.settled'));
    }

    private function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }

    private function back(string $key, string $message): RedirectResponse
    {
        return redirect()->route('app.channels')->with($key, $message);
    }
}
