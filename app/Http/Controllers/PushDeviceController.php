<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Livewire\Operator\OperatorNotificationPreferences;
use App\Models\User;
use App\Services\Push\PushDevices;
use App\Support\Push\WebPushConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Release 2 · B — a person's push devices, from the Notification preferences page ({@see OperatorNotificationPreferences}).
 * SELF-ONLY: every action is on `$request->user()`'s own devices; the user is never a request field.
 *
 *   · store    — "Turn on for this device": the browser's subscription (JSON, from the page's script) is checked and kept
 *   · destroy  — "Turn off for this device": the browser's address, removed if it is this person's
 *   · test     — "Send a test": one push to each of their devices, NOW (not queued), and the count of what happened
 *   · forget   — the device list's Remove: one of their devices by id (a form post)
 *
 * Each refuses while push is not set up — there is nothing to switch on.
 */
class PushDeviceController extends Controller
{
    public function store(Request $request, PushDevices $devices): JsonResponse
    {
        if (! WebPushConfig::ready()) {
            return response()->json(['message' => __('php/http/controllers/push_device_controller.not_set_up')], 409);
        }

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:200'],
            'contentEncoding' => ['nullable', 'string', 'max:16'],
            // 2026-12-12 — the page-load re-registration (a browser that renewed its subscription on its own, or a key rotation)
            // names the device it REPLACES by the sha256 of its old address (the address itself never leaves the browser again)
            'replaces' => ['nullable', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ]);

        // ⚠️ 2026-12-12 — a REPLACEMENT is only for a device that is still this person's: one removed on purpose (a password change,
        //    "sign out everywhere else", Remove) must stay removed, so a page-load re-registration for it is refused and stores nothing.
        $replaces = (string) ($data['replaces'] ?? '');
        if ($replaces !== '' && ! $devices->hasHash($this->user($request), $replaces)) {
            return response()->json(['message' => __('php/http/controllers/push_device_controller.refused_other')], 410);
        }

        try {
            $device = $devices->add(
                $this->user($request),
                (string) $data['endpoint'],
                (string) $data['keys']['p256dh'],
                (string) $data['keys']['auth'],
                (string) ($data['contentEncoding'] ?? 'aes128gcm'),
                (string) $request->userAgent(),
            );
        } catch (InvalidArgumentException $e) {
            $reason = match ($e->getMessage()) {
                'endpoint' => __('php/http/controllers/push_device_controller.refused_endpoint'),
                'keys' => __('php/http/controllers/push_device_controller.refused_keys'),
                'encoding' => __('php/http/controllers/push_device_controller.refused_encoding'),
                'too_many' => __('php/http/controllers/push_device_controller.refused_too_many', ['count' => PushDevices::MAX_DEVICES]),
                default => __('php/http/controllers/push_device_controller.refused_other'),
            };

            return response()->json(['message' => $reason], 422);
        }

        // the old row goes only AFTER the new one is stored (a refused new one leaves the old device as it was), and only this
        // person's own (removeHash is scoped to the user — a hash of someone else's device removes nothing)
        if ($replaces !== '' && $replaces !== $device->endpoint_hash) {
            $devices->removeHash($this->user($request), $replaces);
        }

        return response()->json([
            'ok' => true,
            'device' => $device->device_label,
            'devices' => $devices->count($this->user($request)),
        ]);
    }

    public function destroy(Request $request, PushDevices $devices): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);
        $removed = $devices->removeEndpoint($this->user($request), (string) $data['endpoint']);

        return response()->json(['ok' => true, 'removed' => $removed, 'devices' => $devices->count($this->user($request))]);
    }

    public function test(Request $request, PushDevices $devices): JsonResponse
    {
        if (! WebPushConfig::ready()) {
            return response()->json(['message' => __('php/http/controllers/push_device_controller.not_set_up')], 409);
        }

        $result = $devices->deliver($this->user($request), PushDevices::payload(
            __('php/http/controllers/push_device_controller.test_title'),
            __('php/http/controllers/push_device_controller.test_body'),
            route('app.notification-preferences'),
            'vyrobel-push-test',
        ));

        return response()->json(['ok' => true] + $result + ['devices' => $devices->count($this->user($request))]);
    }

    public function forget(Request $request, PushDevices $devices, string $device): RedirectResponse
    {
        $devices->removeById($this->user($request), $device);

        // 2026-12-12 — both realms mount this controller; each goes back to its own preferences page
        $page = $request->routeIs('owner.*') ? 'owner.notification-preferences' : 'app.notification-preferences';

        return redirect()->to(route($page))
            ->with('prefs_notice', __('php/http/controllers/push_device_controller.device_removed'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
