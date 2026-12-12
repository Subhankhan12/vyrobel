<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\NotificationPreference;
use App\Models\PushPreference;
use App\Models\User;
use App\Notifications\FeedNotification;
use App\Support\Push\WebPushConfig;

/**
 * The per-user notification preference store + THE DELIVERY GATE (Phase 3 · Sub-gate 2).
 *
 * ⚠️ PREFERENCES GENUINELY GATE DELIVERY. {@see allows()} is called from {@see FeedNotification::via()}
 * BEFORE a notification is delivered, so an OFF toggle actually suppresses that notification on that channel — it
 * is never cosmetic. Mutation-proven: make via() ignore this and an off toggle stops suppressing.
 *
 * ⚠️ ALWAYS-ON (security). Events flagged `always_on` (sign-ins, bank/payout changes — the "Account & security"
 * group) can NEVER be suppressed: {@see allows()} short-circuits to true, and {@see save()} forces them enabled.
 *
 * ⚠️ TYPED, not KV. The event_key is validated against this fixed {@see CATALOG} (a constrained set), the channel
 * is an enum, the value a bool — a purpose-built typed store, not the dormant generic `settings` scaffold.
 *
 * SELF-ONLY: writes are always for the passed authenticated User (never a request id).
 */
class NotificationPreferences
{
    /** The channels a preference can gate. `in_app` → the database feed (wired now); `email` → mail (Sub-gate 4). */
    public const CHANNELS = ['in_app', 'email'];

    /**
     * Release 2 · B — the third channel, browser and device PUSH: the back office's events, and since 2026-12-12 (D-PUSH-OWNER) the
     * owner portal's too — both pages offer a push column, so everyone it reaches can switch it off. Never a guest (their page has
     * no push column). Stored in its own table ({@see PushPreference}) — `notification_preferences`
     * keeps its enum of two; the gate, the catalogue, the defaults and the always-on rule are the same ones. Default: the in-app
     * default. ⚠️ An event OUTSIDE the catalogue never pushes (in-app and email fail open; push is the one a person must have asked for).
     */
    public const PUSH = 'push';

    /**
     * The fixed catalog of preference-able events. audience decides which portal's screen shows it; always_on
     * marks the security-critical ones. Defaults are PER CHANNEL: `default` is the in-app default; `email_default`
     * is the email default — email is selective (opt-in) for routine operational events and on for the financial
     * / security / urgent ones, so activating the email channel (Sub-gate 5) doesn't bury users in mail.
     *
     * @var array<string, array{label: string, description: string, group: string, audience: string, always_on: bool, default: bool, email_default: bool}>
     */
    public const CATALOG = [
        // ── Operator ──
        'new_booking' => ['label' => 'New booking', 'description' => 'A booking is confirmed', 'group' => 'Front desk', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'arrivals_today' => ['label' => 'Arrivals due today', 'description' => 'Guests arriving that still need a unit', 'group' => 'Front desk', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'balance_due' => ['label' => 'Balance due at checkout', 'description' => 'An outstanding balance at check-out', 'group' => 'Front desk', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'housekeeping_behind' => ['label' => 'Housekeeping behind', 'description' => 'Turnovers are running late', 'group' => 'Operations', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'urgent_work_order' => ['label' => 'Urgent work order', 'description' => 'A high-priority maintenance ticket opens', 'group' => 'Operations', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => true],
        'unit_out_of_order' => ['label' => 'Unit out of order', 'description' => 'A unit is taken out of service', 'group' => 'Operations', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'maintenance_resolved' => ['label' => 'Work order resolved', 'description' => 'A maintenance work order is resolved', 'group' => 'Operations', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'maintenance_reassigned' => ['label' => 'Work order reassigned', 'description' => 'A maintenance work order is reassigned to you', 'group' => 'Operations', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'owner_payout_sent' => ['label' => 'Owner payout sent', 'description' => 'A payout is disbursed to an owner', 'group' => 'Finance', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => true],
        'statement_finalized' => ['label' => 'Statement ready', 'description' => 'An owner statement is finalized', 'group' => 'Finance', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => true],
        'new_review' => ['label' => 'New review', 'description' => 'A guest leaves a review', 'group' => 'Reputation', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        'low_rating' => ['label' => 'Low rating (under 4★)', 'description' => 'A guest leaves a review rated under 4 stars', 'group' => 'Reputation', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => true],
        'channel_sync_error' => ['label' => 'Channel sync error', 'description' => 'A channel stops syncing', 'group' => 'System', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => true],
        // VY-19 (Release 2 · C) — a channel sold a stay Vyrobel has no room for. Stored since Step 4 and told to nobody.
        'overbooking_conflict' => ['label' => 'Channel overbooking', 'description' => 'A channel booking arrives with no room free', 'group' => 'Front desk', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => true],
        'new_device_login' => ['label' => 'Login from a new device', 'description' => 'Your account signs in somewhere new', 'group' => 'System', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => true],
        'daily_summary' => ['label' => 'Daily morning summary', 'description' => 'A digest of the day at 08:00', 'group' => 'System', 'audience' => 'operator', 'always_on' => false, 'default' => false, 'email_default' => false],
        'schedule_published' => ['label' => 'Schedule published', 'description' => 'Your week’s roster is published', 'group' => 'Operations', 'audience' => 'operator', 'always_on' => false, 'default' => true, 'email_default' => false],
        // ⚠️ ADMIN 01 · PHASE 3 — told after a Vyrobel break-glass session: who, when, why. ALWAYS ON — an organisation
        //    cannot switch off being told that its data was looked at.
        'support_access' => ['label' => 'Vyrobel support access', 'description' => 'Vyrobel support viewed your workspace, read-only — always on', 'group' => 'System', 'audience' => 'operator', 'always_on' => true, 'default' => true, 'email_default' => false],
        // ── Owner ──
        'statement_ready' => ['label' => 'Statement ready', 'description' => 'Your monthly statement is finalized', 'group' => 'Earnings', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => true],
        'payout_sent' => ['label' => 'Payout sent', 'description' => 'When a payout to you is sent, or recorded as paid by bank transfer', 'group' => 'Earnings', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => true],
        'performance_digest' => ['label' => 'Performance digest', 'description' => 'Occupancy & earnings vs last month', 'group' => 'Performance', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => false],
        'terms_changed' => ['label' => 'Terms changed', 'description' => 'A change to commission or fees', 'group' => 'Account', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => true],
        'unit_request_reviewed' => ['label' => 'Unit request reviewed', 'description' => 'Your add-a-unit request is approved or declined', 'group' => 'Account', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => true],
        // ⚠️ OWNER FIX 2 — the owner audit found the portal shows bookings, messages and reviews as full
        // PAGES while the owner could not be NOTIFIED of any of them. These three close that.
        // ⚠️ THEY CARRY THEIR OWN KEYS BECAUSE `audience` IS A SINGLE STRING. `new_booking` and `new_review`
        // already exist as `operator`, and one key cannot serve two portals here — reusing them would have
        // meant flipping the audience and silently stranding every operator. The operator keys are untouched.
        // ── GUEST (guest notifications · GATE 1) ──────────────────────────────────────────────────
        // ⚠️ A NEW KEY, NEVER A FLIP — the same reasoning OwnerNewBookingNotification's docblock records:
        // `audience` is a SINGLE string, so one key cannot serve two portals. Reusing the operator's
        // `new_booking` (or the owner's `owner_new_booking`) would have meant flipping its audience and
        // stranding everyone who relies on it. The guest gets its own key; the other 25 are untouched.
        //
        // ⚠️ `email_default => false` IS LOAD-BEARING, NOT A PREFERENCE. The guest ALREADY receives
        // BookingConfirmationMail on this exact event. NotificationPreferences::allows() falls back to
        // defaultFor() for a non-User notifiable, so an `email_default => true` here would add the 'mail'
        // channel in FeedNotification::via() and the guest would be emailed TWICE. This notification is
        // IN-APP ONLY, additive to the existing email — never a replacement for it.
        //
        // ⚠️ NO PER-GUEST TOGGLE (defaults-only, deliberate). NotificationPreference keys on `user_id`, so
        // a Guest cannot hold a stored preference; guests run on these defaults. catalogFor() filters on an
        // exact audience match, so this entry never appears on the operator or owner preferences screen,
        // and NotificationPreferenceController still hard-asserts in_array($audience, ['operator','owner']).
        'guest_booking_confirmed' => ['label' => 'Booking confirmed', 'description' => 'Your booking is confirmed', 'group' => 'Trips', 'audience' => 'guest', 'always_on' => false, 'default' => true, 'email_default' => false],
        'guest_checkin_ready' => ['label' => 'Check-in details ready', 'description' => 'Your self check-in details are available', 'group' => 'Trips', 'audience' => 'guest', 'always_on' => false, 'default' => true, 'email_default' => false],
        'guest_message_received' => ['label' => 'Message from your host', 'description' => 'The property replied to you', 'group' => 'Trips', 'audience' => 'guest', 'always_on' => false, 'default' => true, 'email_default' => false],
        'guest_payment_due' => ['label' => 'Balance due', 'description' => 'A balance is outstanding before your stay', 'group' => 'Trips', 'audience' => 'guest', 'always_on' => false, 'default' => true, 'email_default' => false],
        'guest_booking_cancelled' => ['label' => 'Booking cancelled', 'description' => 'Your booking was cancelled', 'group' => 'Trips', 'audience' => 'guest', 'always_on' => false, 'default' => true, 'email_default' => false],
        'guest_refund_processed' => ['label' => 'Refund processed', 'description' => 'A refund was processed on your booking', 'group' => 'Trips', 'audience' => 'guest', 'always_on' => false, 'default' => true, 'email_default' => false],
        'guest_review_request' => ['label' => 'Review your stay', 'description' => 'An invitation to review a completed stay', 'group' => 'Trips', 'audience' => 'guest', 'always_on' => false, 'default' => true, 'email_default' => false],
        // ⚠️ ALWAYS-ON, mirroring the owner's `account_security`: a pending erasure of your own account is not
        // a preference. allows() short-circuits an always_on key to true BEFORE consulting the defaults, so
        // `email_default` is not read for this one — the double-email guard for G8 is proven by test (the
        // erasure email fires exactly once), not by this value. It is still false, so the row is honest about
        // which channel it means.
        'guest_account_security' => ['label' => 'Account security', 'description' => 'A change to your account or a scheduled deletion', 'group' => 'Account', 'audience' => 'guest', 'always_on' => true, 'default' => true, 'email_default' => false],

        'owner_new_booking' => ['label' => 'New booking', 'description' => 'A booking is confirmed on one of your units', 'group' => 'Performance', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => false],
        'owner_review_posted' => ['label' => 'Review posted', 'description' => 'A guest review is published on one of your units', 'group' => 'Performance', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => false],
        // ⚠️ NOT "Guest message" (the wireframe's label): owner↔guest messaging does not exist — a thread is
        // `guest_id` XOR `owner_id`, and an owner's threads are with their operator. Naming it after guests
        // would advertise a channel the owner has not got.
        'owner_message' => ['label' => 'New message', 'description' => 'Your management team sends you a message', 'group' => 'Account', 'audience' => 'owner', 'always_on' => false, 'default' => true, 'email_default' => false],
        'account_security' => ['label' => 'Account & security', 'description' => 'Sign-ins and bank changes — always on', 'group' => 'Account', 'audience' => 'owner', 'always_on' => true, 'default' => true, 'email_default' => true],
        // ⚠️ CLUSTER E follow-up — somebody read a stored arrival credential for a unit this owner owns.
        // ALWAYS-ON for the same reason the two rows around it are: a credential to your own building being
        // read is not a preference. ⚠️ A reveal is SILENT where an overwrite is DETECTABLE, so this feed row
        // is the only thing that makes it visible to the owner without them opening an audit log.
        'arrival_secret_revealed' => ['label' => 'Arrival details viewed', 'description' => 'Someone viewed a stored door code or wifi password for your unit — always on', 'group' => 'Account', 'audience' => 'owner', 'always_on' => true, 'default' => true, 'email_default' => true],
        // ⚠️⚠️ R-ARCHIVE (founder ruling, 2026-09-19) — F-24. A property carrying an owner's units can be
        // archived, and until FIX 43 the owner was told NOTHING: their units simply stopped appearing.
        // ⚠️ ALWAYS ON, DELIBERATELY, AND THIS IS A PRODUCT-VISIBLE CHOICE. The ruling is that the owner is
        //    NOTIFIED of an event that CANNOT BE UNDONE — nothing is ever un-archived. A notice the owner can
        //    switch off would satisfy the letter of that and reinstate exactly the silence F-24 names, for the
        //    one event where there is no second chance to find out. It also guarantees the `database` row that
        //    RECORDS the send (FIX 34's lesson: a mail with no record cannot be spoken about afterwards).
        //    ⚠️ The founder can reverse this to a toggle; it is recorded here so the choice is visible.
        'property_archived' => ['label' => 'Property archived', 'description' => 'A property holding your units was archived — permanent, and always on', 'group' => 'Account', 'audience' => 'owner', 'always_on' => true, 'default' => true, 'email_default' => true],
    ];

    /**
     * THE GATE: may this notification be delivered to this notifiable on this channel? Unknown events fail OPEN
     * (never silently drop a notification); always_on can't be suppressed; otherwise the user's stored preference,
     * or the catalog default when they have none. A non-User notifiable (a guest email address in Phase 4) uses
     * the default (it has no personal preferences yet).
     */
    public function allows(object $notifiable, string $eventKey, string $channel): bool
    {
        if ($channel === self::PUSH) {
            return $this->allowsPush($notifiable, $eventKey);
        }

        $entry = self::CATALOG[$eventKey] ?? null;
        if ($entry === null) {
            return true;
        }
        if ($entry['always_on']) {
            return true;
        }
        if (! $notifiable instanceof User) {
            return $this->defaultFor($entry, $channel);
        }

        $pref = NotificationPreference::query()
            ->where('user_id', $notifiable->getKey())
            ->where('event_key', $eventKey)
            ->where('channel', $channel)
            ->first();

        return $pref !== null ? (bool) $pref->enabled : $this->defaultFor($entry, $channel);
    }

    /**
     * Release 2 · B — the PUSH gate: push set up on this site, a catalogue event of the back office, a person (never a guest
     * address), and their stored choice or the default; always-on events always push. Whether they HAVE a device is
     * {@see FeedNotification::via()}'s question, not a preference.
     */
    private function allowsPush(object $notifiable, string $eventKey): bool
    {
        $entry = self::CATALOG[$eventKey] ?? null;
        if (! WebPushConfig::ready() || $entry === null || ! in_array(self::PUSH, self::channelsFor($entry['audience']), true)
            || ! $notifiable instanceof User) {
            return false;
        }
        if ($entry['always_on']) {
            return true;
        }

        $pref = PushPreference::query()
            ->where('user_id', $notifiable->getKey())
            ->where('event_key', $eventKey)
            ->first();

        return $pref !== null ? (bool) $pref->enabled : $this->defaultFor($entry, self::PUSH);
    }

    /**
     * The channels an audience's page shows — the back office and (2026-12-12) the owner portal have push as a third column.
     *
     * @return list<string>
     */
    public static function channelsFor(string $audience): array
    {
        return in_array($audience, self::PUSH_AUDIENCES, true) ? [...self::CHANNELS, self::PUSH] : self::CHANNELS;
    }

    /** The audiences whose preferences page offers push (and so whose events may push). A guest never: no column to switch it off. */
    public const PUSH_AUDIENCES = ['operator', 'owner'];

    /**
     * The channels a save WRITES: the ones shown, less push while push is not set up — its column is not offered then, and a save
     * must not turn every push choice off because the boxes were not on the page.
     *
     * @return list<string>
     */
    public static function writableChannelsFor(string $audience): array
    {
        return array_values(array_filter(self::channelsFor($audience),
            fn (string $channel): bool => $channel !== self::PUSH || WebPushConfig::ready()));
    }

    /** One stored choice — push in its own table, the other two in `notification_preferences`. */
    private function write(User $user, string $eventKey, string $channel, bool $on): void
    {
        if ($channel === self::PUSH) {
            PushPreference::query()->updateOrCreate(
                ['user_id' => $user->getKey(), 'event_key' => $eventKey],
                ['enabled' => $on],
            );

            return;
        }

        NotificationPreference::query()->updateOrCreate(
            ['user_id' => $user->getKey(), 'event_key' => $eventKey, 'channel' => $channel],
            ['enabled' => $on],
        );
    }

    /**
     * The default on/off for one channel when a user has no stored row — `email_default` for email, `default` for
     * in-app. Keeps the per-channel default in ONE place so the gate ({@see allows()}) and the screen
     * ({@see statesFor()}) can never disagree about what "no preference yet" means.
     *
     * @param  array{always_on: bool, default: bool, email_default: bool, ...}  $entry
     */
    private function defaultFor(array $entry, string $channel): bool
    {
        return $channel === 'email' ? $entry['email_default'] : $entry['default'];
    }

    /**
     * Persist an audience's toggles for the authenticated user (SELF-ONLY). always_on events are forced enabled,
     * so they can never be turned off.
     *
     * @param  array<string, array<string, bool>>  $enabled  event_key → channel → on
     */
    public function save(User $user, string $audience, array $enabled): void
    {
        foreach (self::catalogFor($audience) as $key => $entry) {
            foreach (self::writableChannelsFor($audience) as $channel) {
                $on = $entry['always_on'] ? true : (bool) ($enabled[$key][$channel] ?? false);

                $this->write($user, $key, $channel, $on);
            }
        }
    }

    /**
     * Switch ONE event on or off on every channel for the authenticated user (SELF-ONLY) — the Security page's login-alerts switch
     * (2026-10-24), the same stored rows Notification preferences reads and writes, so the two can never disagree. An always-on
     * event cannot be switched (it is refused, never silently written).
     */
    public function setEvent(User $user, string $eventKey, bool $on): void
    {
        $entry = self::CATALOG[$eventKey] ?? null;
        if ($entry === null || $entry['always_on']) {
            throw new \InvalidArgumentException("{$eventKey} cannot be switched.");
        }

        foreach (self::writableChannelsFor($entry['audience']) as $channel) {
            $this->write($user, $eventKey, $channel, $on);
        }
    }

    /**
     * The current on/off state for every (event, channel) in an audience — stored preference over catalog
     * default; always_on forced on. Drives the preferences screen.
     *
     * @return array<string, array<string, bool>>
     */
    public function statesFor(User $user, string $audience): array
    {
        $stored = NotificationPreference::query()
            ->where('user_id', $user->getKey())
            ->get()
            ->keyBy(fn (NotificationPreference $p): string => $p->event_key.'|'.$p->channel);
        $channels = self::channelsFor($audience);
        $push = in_array(self::PUSH, $channels, true)
            ? PushPreference::query()->where('user_id', $user->getKey())->get()->keyBy('event_key')
            : collect();

        $out = [];
        foreach (self::catalogFor($audience) as $key => $entry) {
            foreach ($channels as $channel) {
                $pref = $channel === self::PUSH ? $push->get($key) : $stored->get($key.'|'.$channel);
                $out[$key][$channel] = $entry['always_on']
                    ? true
                    : ($pref instanceof NotificationPreference || $pref instanceof PushPreference ? (bool) $pref->enabled : $this->defaultFor($entry, $channel));
            }
        }

        return $out;
    }

    /**
     * The catalog entries for one audience ('operator' | 'owner'), preserving order.
     *
     * @return array<string, array{label: string, description: string, group: string, audience: string, always_on: bool, default: bool, email_default: bool}>
     */
    public static function catalogFor(string $audience): array
    {
        $entries = array_filter(self::CATALOG, fn (array $entry): bool => $entry['audience'] === $audience);

        // I18N-01 — the label and description a person reads, in their language, by event KEY (the key never changes).
        foreach ($entries as $key => $entry) {
            $entries[$key]['label'] = self::eventLabel($key);
            $entries[$key]['description'] = self::eventDescription($key);
        }

        return $entries;
    }

    /** The event's name as a person reads it, by event key (the CATALOG's English is the fallback for an unknown key). */
    public static function eventLabel(string $key): string
    {
        return match ($key) {
            'new_booking' => __('php/services/notification_preferences.new_booking_label'),
            'arrivals_today' => __('php/services/notification_preferences.arrivals_today_label'),
            'balance_due' => __('php/services/notification_preferences.balance_due_label'),
            'housekeeping_behind' => __('php/services/notification_preferences.housekeeping_behind_label'),
            'urgent_work_order' => __('php/services/notification_preferences.urgent_work_order_label'),
            'unit_out_of_order' => __('php/services/notification_preferences.unit_out_of_order_label'),
            'maintenance_resolved' => __('php/services/notification_preferences.maintenance_resolved_label'),
            'maintenance_reassigned' => __('php/services/notification_preferences.maintenance_reassigned_label'),
            'owner_payout_sent' => __('php/services/notification_preferences.owner_payout_sent_label'),
            'statement_finalized' => __('php/services/notification_preferences.statement_finalized_label'),
            'new_review' => __('php/services/notification_preferences.new_review_label'),
            'low_rating' => __('php/services/notification_preferences.low_rating_label'),
            'channel_sync_error' => __('php/services/notification_preferences.channel_sync_error_label'),
            'overbooking_conflict' => __('php/services/notification_preferences.overbooking_conflict_label'),
            'new_device_login' => __('php/services/notification_preferences.new_device_login_label'),
            'daily_summary' => __('php/services/notification_preferences.daily_summary_label'),
            'schedule_published' => __('php/services/notification_preferences.schedule_published_label'),
            'support_access' => __('php/services/notification_preferences.support_access_label'),
            'statement_ready' => __('php/services/notification_preferences.statement_ready_label'),
            'payout_sent' => __('php/services/notification_preferences.payout_sent_label'),
            'performance_digest' => __('php/services/notification_preferences.performance_digest_label'),
            'terms_changed' => __('php/services/notification_preferences.terms_changed_label'),
            'unit_request_reviewed' => __('php/services/notification_preferences.unit_request_reviewed_label'),
            'guest_booking_confirmed' => __('php/services/notification_preferences.guest_booking_confirmed_label'),
            'guest_checkin_ready' => __('php/services/notification_preferences.guest_checkin_ready_label'),
            'guest_message_received' => __('php/services/notification_preferences.guest_message_received_label'),
            'guest_payment_due' => __('php/services/notification_preferences.guest_payment_due_label'),
            'guest_booking_cancelled' => __('php/services/notification_preferences.guest_booking_cancelled_label'),
            'guest_refund_processed' => __('php/services/notification_preferences.guest_refund_processed_label'),
            'guest_review_request' => __('php/services/notification_preferences.guest_review_request_label'),
            'guest_account_security' => __('php/services/notification_preferences.guest_account_security_label'),
            'owner_new_booking' => __('php/services/notification_preferences.owner_new_booking_label'),
            'owner_review_posted' => __('php/services/notification_preferences.owner_review_posted_label'),
            'owner_message' => __('php/services/notification_preferences.owner_message_label'),
            'account_security' => __('php/services/notification_preferences.account_security_label'),
            'arrival_secret_revealed' => __('php/services/notification_preferences.arrival_secret_revealed_label'),
            'property_archived' => __('php/services/notification_preferences.property_archived_label'),
            default => self::CATALOG[$key]['label'] ?? $key,
        };
    }

    /** The event's one-line description as a person reads it, by event key. */
    public static function eventDescription(string $key): string
    {
        return match ($key) {
            'new_booking' => __('php/services/notification_preferences.new_booking_description'),
            'arrivals_today' => __('php/services/notification_preferences.arrivals_today_description'),
            'balance_due' => __('php/services/notification_preferences.balance_due_description'),
            'housekeeping_behind' => __('php/services/notification_preferences.housekeeping_behind_description'),
            'urgent_work_order' => __('php/services/notification_preferences.urgent_work_order_description'),
            'unit_out_of_order' => __('php/services/notification_preferences.unit_out_of_order_description'),
            'maintenance_resolved' => __('php/services/notification_preferences.maintenance_resolved_description'),
            'maintenance_reassigned' => __('php/services/notification_preferences.maintenance_reassigned_description'),
            'owner_payout_sent' => __('php/services/notification_preferences.owner_payout_sent_description'),
            'statement_finalized' => __('php/services/notification_preferences.statement_finalized_description'),
            'new_review' => __('php/services/notification_preferences.new_review_description'),
            'low_rating' => __('php/services/notification_preferences.low_rating_description'),
            'channel_sync_error' => __('php/services/notification_preferences.channel_sync_error_description'),
            'overbooking_conflict' => __('php/services/notification_preferences.overbooking_conflict_description'),
            'new_device_login' => __('php/services/notification_preferences.new_device_login_description'),
            'daily_summary' => __('php/services/notification_preferences.daily_summary_description'),
            'schedule_published' => __('php/services/notification_preferences.schedule_published_description'),
            'support_access' => __('php/services/notification_preferences.support_access_description'),
            'statement_ready' => __('php/services/notification_preferences.statement_ready_description'),
            'payout_sent' => __('php/services/notification_preferences.payout_sent_description'),
            'performance_digest' => __('php/services/notification_preferences.performance_digest_description'),
            'terms_changed' => __('php/services/notification_preferences.terms_changed_description'),
            'unit_request_reviewed' => __('php/services/notification_preferences.unit_request_reviewed_description'),
            'guest_booking_confirmed' => __('php/services/notification_preferences.guest_booking_confirmed_description'),
            'guest_checkin_ready' => __('php/services/notification_preferences.guest_checkin_ready_description'),
            'guest_message_received' => __('php/services/notification_preferences.guest_message_received_description'),
            'guest_payment_due' => __('php/services/notification_preferences.guest_payment_due_description'),
            'guest_booking_cancelled' => __('php/services/notification_preferences.guest_booking_cancelled_description'),
            'guest_refund_processed' => __('php/services/notification_preferences.guest_refund_processed_description'),
            'guest_review_request' => __('php/services/notification_preferences.guest_review_request_description'),
            'guest_account_security' => __('php/services/notification_preferences.guest_account_security_description'),
            'owner_new_booking' => __('php/services/notification_preferences.owner_new_booking_description'),
            'owner_review_posted' => __('php/services/notification_preferences.owner_review_posted_description'),
            'owner_message' => __('php/services/notification_preferences.owner_message_description'),
            'account_security' => __('php/services/notification_preferences.account_security_description'),
            'arrival_secret_revealed' => __('php/services/notification_preferences.arrival_secret_revealed_description'),
            'property_archived' => __('php/services/notification_preferences.property_archived_description'),
            default => self::CATALOG[$key]['description'] ?? '',
        };
    }

    /**
     * A group's heading as a person reads it, by the group CODE stored in {@see CATALOG} (the English name, which stays
     * the array key in {@see groupedFor()} — never key an array by a translated label).
     */
    public static function groupLabel(string $group): string
    {
        return match ($group) {
            'Front desk' => __('php/services/notification_preferences.group_front_desk'),
            'Operations' => __('php/services/notification_preferences.group_operations'),
            'Finance' => __('php/services/notification_preferences.group_finance'),
            'Reputation' => __('php/services/notification_preferences.group_reputation'),
            'System' => __('php/services/notification_preferences.group_system'),
            'Earnings' => __('php/services/notification_preferences.group_earnings'),
            'Performance' => __('php/services/notification_preferences.group_performance'),
            'Account' => __('php/services/notification_preferences.group_account'),
            'Trips' => __('php/services/notification_preferences.group_trips'),
            default => $group,
        };
    }

    /** Whether an event is ALWAYS-ON (security) — such events ignore quiet hours + can't be toggled off. */
    public static function isAlwaysOn(string $eventKey): bool
    {
        return (bool) (self::CATALOG[$eventKey]['always_on'] ?? false);
    }

    /**
     * The audience's events grouped by their UI group, each with its current on/off state — drives the
     * preferences screen. The array is keyed by the group CODE (its English name); a screen prints the heading
     * through {@see groupLabel()}. Each event's label and description are already in the reader's language.
     *
     * @return array<string, list<array{key: string, label: string, description: string, always_on: bool, state: array<string, bool>}>>
     */
    public function groupedFor(User $user, string $audience): array
    {
        $states = $this->statesFor($user, $audience);
        $groups = [];

        foreach (self::catalogFor($audience) as $key => $entry) {
            $groups[$entry['group']][] = [
                'key' => $key,
                'label' => $entry['label'],
                'description' => $entry['description'],
                'always_on' => $entry['always_on'],
                'state' => $states[$key],
            ];
        }

        return $groups;
    }
}
