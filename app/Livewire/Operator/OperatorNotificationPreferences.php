<?php

declare(strict_types=1);

namespace App\Livewire\Operator;

use App\Http\Controllers\NotificationPreferenceController;
use App\Livewire\Operator\Concerns\FormatsOperatorData;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\FeedNotification;
use App\Services\NotificationPreferences;
use App\Services\Push\PushDevices;
use App\Support\Push\WebPushConfig;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Operator NOTIFICATION PREFERENCES (#90 exact-match; the operator side of #79) — the AUTHENTICATED user's own
 * per-event toggles, rebuilt to `Operator Notification Preferences.html` on the SHARED {@see NotificationPreferences}
 * engine + {@see NotificationPreferenceController} (audience 'operator'), the same engine the owner page uses. The
 * self-only write is a POST; the EMAIL column genuinely gates delivery (via {@see NotificationPreferences::allows()}
 * → {@see FeedNotification::via()}, mutation-proven), quiet hours are real, always-on events lock.
 *
 * ⚠️ HONESTY (#39): SMS has NO provider, so it is HONEST-GATED (display-only, disabled, NEVER a submitted field, never a fake
 * send). PUSH (Release 2 · B) is REAL once the site has its VAPID keys ({@see WebPushConfig}): the Push card reads THIS browser
 * (supported? blocked? switched on here?) and the server (how many devices), the boxes are real choices that gate delivery like
 * email, and a test push really goes out. Without the keys it says "not set up" and its boxes stay display-only — never a box that
 * saves a choice nothing would act on. The real `in_app` channel (not a wireframe column) is preserved via hidden inputs so
 * the feed keeps working. The daily digest stores the real `daily_summary` pref but is not dispatched yet (no job).
 */
#[Layout('components.layouts.operator')]
class OperatorNotificationPreferences extends Component
{
    use FormatsOperatorData;

    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();
        $groups = app(NotificationPreferences::class)->groupedFor($user, 'operator');

        // Pull the daily summary OUT of the grid → it drives the wireframe's separate "Daily digest email" card.
        $digest = null;
        foreach ($groups as $groupName => $events) {
            $groups[$groupName] = array_values(array_filter($events, function (array $e) use (&$digest): bool {
                if ($e['key'] === 'daily_summary') {
                    $digest = $e;

                    return false;
                }

                return true;
            }));
        }
        $groups = array_filter($groups, fn (array $events): bool => $events !== []);

        // PUSH (Release 2 · B) — the server's half of the truth; the browser's half is read by the page's script
        $pushReady = WebPushConfig::ready();
        $devices = $pushReady ? app(PushDevices::class)->devices($user) : collect();

        return view('livewire.operator.notification-preferences', [
            'viewer' => $this->viewer(),
            'groups' => $groups,
            'digest' => $digest,
            'email' => (string) ($user->email ?? ''),
            // HONESTY (#39): the "Verified" badge must reflect the REAL email_verified_at, never a hardcoded label.
            'emailVerified' => $user->email_verified_at !== null,
            'quietStart' => $user->quiet_hours_start !== null ? substr((string) $user->quiet_hours_start, 0, 5) : '22:00',
            'quietEnd' => $user->quiet_hours_end !== null ? substr((string) $user->quiet_hours_end, 0, 5) : '07:00',
            'quietOn' => $user->quiet_hours_start !== null && $user->quiet_hours_end !== null,
            'pushReady' => $pushReady,
            'pushDevices' => $devices->map(fn (PushSubscription $d): array => [
                'id' => $d->id,
                'label' => $d->device_label ?? __('livewire/operator/notification-preferences.device_unknown'),
                // relative times ("3 minutes ago", in the reader's language): a person's own devices have no property timezone
                'added' => $d->created_at?->diffForHumans(),
                'lastSent' => $d->last_sent_at?->diffForHumans(),
                'lastFailed' => $d->last_failed_at !== null && ($d->last_sent_at === null || $d->last_failed_at->gt($d->last_sent_at))
                    ? ['reason' => (string) $d->last_failure, 'date' => $d->last_failed_at->diffForHumans()]
                    : null,
            ])->all(),
            // for the page's script: the public key browsers subscribe with, and which of this person's devices the server
            // knows (by the sha256 of the address — the address itself never goes back to the page)
            'pushBoot' => $pushReady ? [
                'key' => WebPushConfig::publicKey(),
                'known' => $devices->pluck('endpoint_hash')->values()->all(),
                'devices' => $devices->count(),
                'sw' => '/push-sw.js?v='.substr((string) @sha1_file(public_path('push-sw.js')), 0, 10),
                'scope' => '/app/',
                'csrf' => csrf_token(),
                'routes' => ['store' => route('app.push.store'), 'destroy' => route('app.push.destroy'), 'test' => route('app.push.test')],
            ] : null,
        ]);
    }
}
