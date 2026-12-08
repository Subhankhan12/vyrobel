<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\SyncJob;
use App\Services\Channex\ChannexInbound;
use App\Services\Channex\ChannexNotSetUp;
use App\Services\Channex\ChannexRequestFailed;
use App\Services\Channex\ChannexSetupService;
use App\Support\Operator\OperatorWorkspace;
use App\Support\Property\PropertyContext;
use App\Support\Property\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/**
 * Release 2 · C — what an operator does with a property's Channex connection, from the Channels page: connect it, send everything
 * now, re-read its OTA list, open Channex's own channel screen (where the Booking.com / Airbnb / Expedia / Vrbo logins are typed —
 * never here), switch one OTA on or off, disconnect it, and try a failed booking again.
 *
 * Gated on the route: `can:availability.manage` (the permission that already edits what is for sale) + the Pro plan's `channels`
 * feature. Every property and channel is found inside the person's allow-list (404 otherwise); a read-only workspace changes nothing.
 * Every change is recorded inside the services, never here.
 */
class ChannelConnectionController extends Controller
{
    public function connect(Request $request, ChannexSetupService $setup, string $property): RedirectResponse
    {
        if ($refused = $this->refuseIfReadOnly()) {
            return $refused;
        }
        $model = app(PropertyScope::class)->property($property);

        return $this->attempt(fn () => $setup->start($model, $this->actor($request)), __('php/http/controllers/operator/channel_connection_controller.connect_started', ['property' => (string) $model->name]));
    }

    public function sync(Request $request, ChannexSetupService $setup, string $channel): RedirectResponse
    {
        if ($refused = $this->refuseIfReadOnly()) {
            return $refused;
        }
        $model = $this->channel($channel);

        try {
            $queued = $setup->fullSync($model, $this->actor($request));
        } catch (ChannexNotSetUp) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.not_set_up'));
        } catch (RuntimeException) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.not_connected'));
        }

        return $queued
            ? $this->back('channels_notice', __('php/http/controllers/operator/channel_connection_controller.sync_started'))
            : $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.sync_once_a_day'));
    }

    public function refresh(ChannexInbound $inbound, string $channel): RedirectResponse
    {
        if ($refused = $this->refuseIfReadOnly()) {
            return $refused;
        }
        $model = $this->channel($channel);

        return $this->attempt(fn () => $inbound->refreshOtas($model), __('php/http/controllers/operator/channel_connection_controller.refreshed'));
    }

    public function link(Request $request, ChannexSetupService $setup, string $channel): RedirectResponse
    {
        if ($refused = $this->refuseIfReadOnly()) {
            return $refused;
        }
        $model = $this->channel($channel);
        $name = mb_substr(trim((string) ($request->user()->name ?? '')), 0, 60);

        try {
            $url = $setup->channelSetupLink($model, $name !== '' ? $name : 'Vyrobel');
        } catch (ChannexNotSetUp) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.not_set_up'));
        } catch (ChannexRequestFailed) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.channex_refused'));
        } catch (RuntimeException) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.not_connected'));
        }

        // The link is single-use and lasts 15 minutes: shown once, never stored beyond this one redirect.
        return $this->back('channels_link', $url);
    }

    public function ota(Request $request, ChannexSetupService $setup, string $channel): RedirectResponse
    {
        if ($refused = $this->refuseIfReadOnly()) {
            return $refused;
        }
        $model = $this->channel($channel);
        $data = $request->validate([
            'ota_id' => ['required', 'string', 'max:80'],
            'active' => ['required', 'boolean'],
        ]);
        $active = (bool) $data['active'];

        try {
            $setup->setOtaActive($model, (string) $data['ota_id'], $active, $this->actor($request));
        } catch (ChannexNotSetUp) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.not_set_up'));
        } catch (ChannexRequestFailed) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.channex_refused'));
        } catch (RuntimeException) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.unknown_ota'));
        }

        return $this->back('channels_notice', $active ? __('php/http/controllers/operator/channel_connection_controller.ota_on') : __('php/http/controllers/operator/channel_connection_controller.ota_off'));
    }

    public function disconnect(ChannexSetupService $setup, string $channel): RedirectResponse
    {
        if ($refused = $this->refuseIfReadOnly()) {
            return $refused;
        }
        $setup->disconnect($this->channel($channel));

        return $this->back('channels_notice', __('php/http/controllers/operator/channel_connection_controller.disconnected'));
    }

    public function retry(Request $request, ChannexInbound $inbound, string $syncJob): RedirectResponse
    {
        if ($refused = $this->refuseIfReadOnly()) {
            return $refused;
        }
        $channelIds = Channel::query()->whereIn('property_id', app(PropertyContext::class)->accessibleIds())->pluck('id');
        $job = SyncJob::query()->whereIn('channel_id', $channelIds)->findOrFail($syncJob);

        return $inbound->retry($job, $this->actor($request))
            ? $this->back('channels_notice', __('php/http/controllers/operator/channel_connection_controller.retry_started'))
            : $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.nothing_to_retry'));
    }

    private function channel(string $id): Channel
    {
        return app(PropertyScope::class)->channel($id);   // a channel row is a Channex connection (the only provider)
    }

    /** Run one Channex action; a refusal is named on the page, never a 500. */
    private function attempt(callable $action, string $notice): RedirectResponse
    {
        try {
            $action();
        } catch (ChannexNotSetUp) {
            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.not_set_up'));
        } catch (ChannexRequestFailed $e) {
            report($e);

            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.channex_refused'));
        } catch (Throwable $e) {
            report($e);

            return $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.channex_unreachable'));
        }

        return $this->back('channels_notice', $notice);
    }

    private function refuseIfReadOnly(): ?RedirectResponse
    {
        return app(OperatorWorkspace::class)->isReadOnly() ? $this->back('channels_error', __('php/http/controllers/operator/channel_connection_controller.read_only')) : null;
    }

    private function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }

    /** Back to the top of the page, where the message shows (an anchor lower down scrolled it out of sight). */
    private function back(string $key, string $message): RedirectResponse
    {
        return redirect()->route('app.channels')->with($key, $message);
    }
}
