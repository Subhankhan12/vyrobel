{{-- Owner Notifications — exact-match rebuild (#79) to the decoded "Owner Notifications" wireframe, on the REAL
     NotificationPreferences engine. The grid is EMAIL + SMS (the external channels); IN-APP is dropped from the
     UI (the portal feed always records — "statements kept in your portal regardless") but PRESERVED via hidden
     inputs so the feed is never silently turned off.
     🔒 EMAIL is REAL (stored + honored by the owner Mailables via allows()). SMS is HONEST-GATED — display-only,
        clearly "not active until SMS is set up", NEVER a toggle that implies a send (#39). The urgent-bypass
        guarantee is REAL (account_security is always_on → can never be suppressed). #20 self-only controller POST.
     The owner's OWN email/phone are shown (their contact — NOT a guest #28 concern).
     2026-12-12 (D-PUSH-OWNER) — PUSH is REAL here too once the site has its keys: the same "Turn on for this browser" card as the
     back office (x-push.script, x-data="vyPush") and a Push column that gates delivery like email. Without the keys: no column.
     ⚠️ CSP (2026-12-12): every attribute below calls a plain property or a named method of `vyOwnerPrefs` (registered in the
     nonce'd script at the foot) — no inline program — so the page runs under Alpine's CSP build.
     RAW-BLADE RULE: every `@` follows a space, newline or tag. --}}
<x-owner.shell active="notifications"
               :breadcrumb="[['label' => __('livewire/owner/notification-preferences.breadcrumb_settings'), 'url' => route('owner.settings')], ['label' => __('livewire/owner/notification-preferences.title')]]"
               :title="__('livewire/owner/notification-preferences.title')"
               :titleLg="true"
               :subtitle="__('livewire/owner/notification-preferences.subtitle')"
               :viewer="$viewer">
    <style>
        /* ⚠️ x-show ERASES an inline display (XShowInlineDisplayContractTest): the quiet-hours times lay out by class. */
        .vy-nt-times { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        .vy-nt-wrap { max-width:760px; }
        .vy-nt-card { background:rgba(255,252,248,.58); backdrop-filter:blur(22px) saturate(1.15); border:1px solid rgba(255,255,255,.75); border-radius:20px; box-shadow:0 14px 40px rgba(150,90,50,.16), inset 0 1px 0 rgba(255,255,255,.65); }
        .vy-nt-h2 { font-family:var(--vy-display); font-weight:500; font-size:16px; letter-spacing:-.01em; }
        .vy-nt-reach { flex:1 1 200px; display:flex; align-items:center; gap:12px; padding:13px 14px; border-radius:14px; background:rgba(255,255,255,.55); border:1px solid rgba(120,70,40,.12); }
        .vy-nt-ricon { width:34px; height:34px; border-radius:10px; background:rgba(217,102,46,.13); color:#B4400F; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
        .vy-nt-sw { width:40px; height:24px; border-radius:30px; border:none; cursor:pointer; position:relative; flex-shrink:0; transition:background .16s; padding:0; }
        .vy-nt-sw-knob { position:absolute; top:3px; width:18px; height:18px; border-radius:50%; background:#fff; box-shadow:0 2px 6px rgba(60,30,10,.25); transition:left .16s; }
        .vy-nt-cell { width:22px; height:22px; border-radius:7px; display:flex; align-items:center; justify-content:center; padding:0; }
        .vy-nt-row { display:grid; grid-template-columns:1fr 58px 58px; gap:10px; align-items:center; }
        .vy-nt-row.has-push { grid-template-columns:1fr 58px 58px 58px; }
        @media (max-width:420px) { .vy-nt-row.has-push { grid-template-columns:minmax(0,1fr) 44px 44px 44px; gap:6px; } }
        .vy-nt-link { background:none; border:none; padding:0; margin-right:12px; font:inherit; font-size:11.5px; font-weight:600; color:var(--vy-accent-text); cursor:pointer; }
        .vy-nt-link[disabled] { opacity:.55; cursor:wait; }
        .vy-nt-pill { font-size:10.5px; font-weight:600; padding:3px 9px; border-radius:20px; background:rgba(120,70,40,.08); color:var(--vy-muted); flex-shrink:0; }
        .vy-nt-pill.is-on { background:rgba(31,138,91,.14); color:#1F7A50; }
        .vy-nt-note { display:flex; align-items:center; gap:12px; padding:14px 18px; border-radius:16px; background:rgba(120,70,40,.05); border:1px solid rgba(120,70,40,.1); }
        .vy-nt-toast { position:fixed; bottom:28px; right:34px; z-index:60; display:flex; align-items:center; gap:13px; padding:14px 16px 14px 14px; border-radius:15px; background:rgba(255,252,248,.98); backdrop-filter:blur(20px); border:1px solid rgba(255,255,255,.85); box-shadow:0 18px 50px rgba(120,70,40,.28); }
    </style>

    @php
        // the page's starting state, read by vyOwnerPrefs (CSP: data, never an inline program)
        $vyPrefsBoot = [
            'toast' => (bool) session('prefs_notice'),
            'quietOn' => (bool) $quiet['on'],
            'em' => collect($events)->reject(fn (array $e): bool => $e['always_on'])->mapWithKeys(fn (array $e): array => [$e['key'] => (bool) $e['email']])->all(),
            'pu' => collect($events)->reject(fn (array $e): bool => $e['always_on'])->mapWithKeys(fn (array $e): array => [$e['key'] => (bool) ($e['push'] ?? false)])->all(),
            'saved' => __('livewire/owner/notification-preferences.all_saved'),
            'unsaved' => __('livewire/owner/notification-preferences.unsaved_changes'),
        ];
    @endphp
    <script type="application/json" id="vy-owner-prefs-data">@json($vyPrefsBoot)</script>
    <div class="vy-nt-wrap vy-fade" x-data="vyOwnerPrefs">

        <form method="POST" action="{{ route('owner.notification-preferences.update') }}">
            @csrf

            {{-- ══ WHERE WE REACH YOU ══ --}}
            <div class="vy-nt-card" style="padding:20px 22px;margin-bottom:20px">
                <div class="vy-nt-h2" style="margin-bottom:4px">{{ __('livewire/owner/notification-preferences.where_we_reach_you') }}</div>
                <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:14px">
                    {{-- Email — REAL: the owner's notification email + a master toggle (bulk email on/off) --}}
                    <div class="vy-nt-reach">
                        <span class="vy-nt-ricon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2.5"/><path d="M22 7 12 13 2 7"/></svg></span>
                        <span style="min-width:0;flex:1">
                            <span style="display:block;font-size:12.5px;font-weight:500">{{ __('livewire/owner/notification-preferences.channel_email') }}</span>
                            <span style="display:block;font-size:11px;color:var(--vy-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $email }}</span>
                        </span>
                        <button type="button" class="vy-nt-sw" @click="toggleEmail()" :style="emailSwitchStyle" :aria-pressed="emailPressed" aria-label="{{ __('livewire/owner/notification-preferences.email_channel_aria') }}">
                            <span class="vy-nt-sw-knob" :style="emailKnobStyle"></span>
                        </button>
                    </div>
                    @if ($pushReady)
                        {{-- PUSH — REAL (2026-12-12): THIS browser's state read by the shared script (never "On" on a guess), the
                             server's device count, and on / off / a test — the back office's card, in this page's dress. --}}
                        <div class="vy-nt-reach" x-data="vyPush" data-vy-push>
                            <span class="vy-nt-ricon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0-6 6c0 4-1.5 5-2 6h16c-.5-1-2-2-2-6a6 6 0 0 0-6-6z"/><path d="M10 20.5a2 2 0 0 0 4 0"/></svg></span>
                            <span style="min-width:0;flex:1">
                                <span style="display:block;font-size:12.5px;font-weight:500">{{ __('livewire/operator/notification-preferences.channel_push') }}</span>
                                <span style="display:block;font-size:11px;color:var(--vy-muted)" x-text="line()">{{ __('livewire/operator/notification-preferences.push_checking') }}</span>
                                <span style="display:block;font-size:11px;color:var(--vy-muted)" x-text="countText()">{{ trans_choice('livewire/operator/notification-preferences.push_devices_count', $pushBoot['devices'] ?? 0, ['count' => $pushBoot['devices'] ?? 0]) }}</span>
                                <span style="display:block;margin-top:4px">
                                    <button type="button" class="vy-nt-link" x-cloak x-show="isOff" x-on:click="turnOn()" x-bind:disabled="busy">{{ __('livewire/operator/notification-preferences.push_turn_on') }}</button>
                                    <button type="button" class="vy-nt-link" x-cloak x-show="isOn" x-on:click="turnOff()" x-bind:disabled="busy">{{ __('livewire/operator/notification-preferences.push_turn_off') }}</button>
                                    <button type="button" class="vy-nt-link" x-cloak x-show="hasDevices" x-on:click="test()" x-bind:disabled="busy">{{ __('livewire/operator/notification-preferences.push_send_test') }}</button>
                                </span>
                                <span style="display:block;font-size:11px;color:var(--vy-muted);margin-top:2px" role="status" aria-live="polite" x-text="message"></span>
                            </span>
                            <span class="vy-nt-pill" x-bind:class="pillClass" x-text="pill()">…</span>
                        </div>
                    @endif
                    {{-- SMS — HONEST-GATED: the owner's own number (or an honest placeholder); the switch is disabled
                         with a clear "not set up" state. NEVER a toggle that implies a send (#39). --}}
                    <div class="vy-nt-reach" style="opacity:.72" title="{{ __('livewire/owner/notification-preferences.sms_not_set_up_tooltip') }}">
                        <span class="vy-nt-ricon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="3"/><path d="M10 18.5h4"/></svg></span>
                        <span style="min-width:0;flex:1">
                            <span style="display:block;font-size:12.5px;font-weight:500">{{ __('livewire/owner/notification-preferences.channel_sms') }} <span style="font-size:10px;color:var(--vy-muted);font-weight:400">{{ __('livewire/owner/notification-preferences.not_set_up_badge') }}</span></span>
                            <span style="display:block;font-size:11px;color:var(--vy-muted);font-variant-numeric:tabular-nums">{{ $phone ?? __('livewire/owner/notification-preferences.no_phone') }}</span>
                        </span>
                        <span class="vy-nt-sw" style="background:rgba(120,70,40,.14);cursor:not-allowed" aria-hidden="true">
                            <span class="vy-nt-sw-knob" style="left:3px;opacity:.6"></span>
                        </span>
                    </div>
                </div>
                <div style="font-size:11px;color:var(--vy-muted);margin-top:10px">{{ __('livewire/owner/notification-preferences.sms_inactive_note') }}</div>
            </div>

            {{-- ══ WHAT YOU HEAR ABOUT — the per-event × Email/SMS matrix ══ --}}
            <div class="vy-nt-card" style="padding:8px 22px 16px;margin-bottom:20px">
                <div class="vy-nt-row @if ($pushReady) has-push @endif" style="padding:16px 0 10px">
                    <span class="vy-nt-h2">{{ __('livewire/owner/notification-preferences.what_you_hear_about') }}</span>
                    <span style="text-align:center;font-size:10px;font-weight:500;letter-spacing:.06em;text-transform:uppercase" :style="{ color: emailHeadColor }">{{ __('livewire/owner/notification-preferences.channel_email') }}</span>
                    @if ($pushReady)
                        <span style="text-align:center;font-size:10px;font-weight:500;letter-spacing:.06em;text-transform:uppercase;color:var(--vy-accent-text)">{{ __('livewire/operator/notification-preferences.channel_push') }}</span>
                    @endif
                    {{-- ⚠️ This header measured 1.63 — the worst contrast on the page, on the label of the column
                         the owner most needs explained. It also said only "SMS", leaving the whole empty column
                         unexplained inside the grid; the state now travels with the header. --}}
                    <span style="text-align:center;font-size:10px;font-weight:500;letter-spacing:.06em;text-transform:uppercase;color:var(--vy-muted)">{{ __('livewire/owner/notification-preferences.channel_sms') }} <span style="text-transform:none;letter-spacing:0;font-weight:400">{{ __('livewire/owner/notification-preferences.not_set_up_badge') }}</span></span>
                </div>

                @foreach ($events as $e)
                    <div class="vy-nt-row @if ($pushReady) has-push @endif" style="padding:14px 0;border-top:1px solid rgba(120,70,40,.1)">
                        <span style="min-width:0">
                            <span style="display:block;font-size:13.5px;font-weight:500">{{ $e['label'] }}@if ($e['always_on'])<span style="font-size:10px;color:var(--vy-muted);font-weight:400;margin-left:6px">{{ __('livewire/owner/notification-preferences.always_on') }}</span>@endif</span>
                            <span style="display:block;font-size:11.5px;color:var(--vy-muted);margin-top:1px">{{ $e['description'] }}</span>
                        </span>

                        {{-- Preserve the current IN-APP pref (column dropped from the UI, feed unaffected). --}}
                        @if ($e['in_app'])<input type="hidden" name="prefs[{{ $e['key'] }}][in_app]" value="1">@endif

                        {{-- EMAIL cell — REAL --}}
                        @if ($e['always_on'])
                            {{-- Locked ON (always_on) — save() forces it; render fixed-on, submit "1". --}}
                            <input type="hidden" name="prefs[{{ $e['key'] }}][email]" value="1">
                            <span style="display:flex;justify-content:center">
                                <span class="vy-nt-cell" style="border:1px solid transparent;background:linear-gradient(140deg,#E8703A,#C2410C);cursor:default" title="{{ __('livewire/owner/notification-preferences.always_on') }}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 12.5 9.5 17.5 19.5 7"/></svg>
                                </span>
                            </span>
                        @else
                            <input type="hidden" name="prefs[{{ $e['key'] }}][email]" :value="emailValue('{{ $e['key'] }}')">
                            <span style="display:flex;justify-content:center">
                                <button type="button" class="vy-nt-cell"
                                        @click="toggleEmailCell('{{ $e['key'] }}')"
                                        :disabled="emailOff"
                                        :style="emailCellStyle('{{ $e['key'] }}')"
                                        aria-label="{{ __('livewire/owner/notification-preferences.email_cell_aria', ['event' => $e['label']]) }}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" :style="emailTickStyle('{{ $e['key'] }}')"><path d="M4.5 12.5 9.5 17.5 19.5 7"/></svg>
                                </button>
                            </span>
                        @endif

                        {{-- PUSH cell — REAL (2026-12-12): a stored choice that gates delivery like email; always-on locked on --}}
                        @if ($pushReady)
                            @if ($e['always_on'])
                                <input type="hidden" name="prefs[{{ $e['key'] }}][push]" value="1">
                                <span style="display:flex;justify-content:center">
                                    <span class="vy-nt-cell" style="border:1px solid transparent;background:linear-gradient(140deg,#E8703A,#C2410C);cursor:default" title="{{ __('livewire/owner/notification-preferences.always_on') }}">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 12.5 9.5 17.5 19.5 7"/></svg>
                                        <span class="vy-sr-only">{{ __('livewire/operator/notification-preferences.push_always_on_sr', ['event' => $e['label']]) }}</span>
                                    </span>
                                </span>
                            @else
                                <input type="hidden" name="prefs[{{ $e['key'] }}][push]" :value="pushValue('{{ $e['key'] }}')" value="{{ ($e['push'] ?? false) ? '1' : '' }}">
                                <span style="display:flex;justify-content:center">
                                    <button type="button" class="vy-nt-cell"
                                            @click="togglePushCell('{{ $e['key'] }}')"
                                            :style="pushCellStyle('{{ $e['key'] }}')"
                                            :aria-pressed="pushPressed('{{ $e['key'] }}')"
                                            aria-label="{{ __('livewire/operator/notification-preferences.push_me_when_aria', ['event' => $e['label']]) }}">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" :style="pushTickStyle('{{ $e['key'] }}')"><path d="M4.5 12.5 9.5 17.5 19.5 7"/></svg>
                                    </button>
                                </span>
                            @endif
                        @endif

                        {{-- SMS cell — HONEST-GATED: display-only, disabled, off-appearance. No name → never submitted. --}}
                        {{-- ⚠️ An aria-label on a NON-INTERACTIVE span is not reliably exposed — the same P29
                             finding as the unread dot. The operator prefs page already announces this state with
                             real .vy-sr-only TEXT; matched here (the class reached the owner shell at Owner-6). --}}
                        <span style="display:flex;justify-content:center" title="{{ __('livewire/owner/notification-preferences.sms_cell_tooltip') }}">
                            <span class="vy-nt-cell" style="border:1px solid rgba(120,70,40,.16);background:rgba(255,255,255,.4);cursor:not-allowed;opacity:.55"><span class="vy-sr-only">{{ __('livewire/owner/notification-preferences.sms_cell_sr', ['event' => $e['label']]) }}</span></span>
                        </span>
                    </div>
                @endforeach
            </div>

            {{-- ══ THE GUARANTEE (real — account_security is always_on; no marketing event exists) ══ --}}
            <div class="vy-nt-note" style="margin-bottom:18px">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="var(--vy-muted)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><path d="M12 3a6 6 0 0 0-6 6c0 4-1.5 5-2 6h16c-.5-1-2-2-2-6a6 6 0 0 0-6-6z"/><path d="M10 20.5a2 2 0 0 0 4 0"/></svg>
                <span style="min-width:0;flex:1;font-size:12px;color:var(--vy-muted);line-height:1.5">{{ __('livewire/owner/notification-preferences.guarantee') }}</span>
            </div>

            {{-- ══ QUIET HOURS (real, kept — the wireframe omits it; a shipped feature we don't drop) ══ --}}
            <div class="vy-nt-card" style="padding:16px 20px;margin-bottom:18px">
                <label style="display:flex;align-items:center;gap:9px;cursor:pointer">
                    <input type="checkbox" name="quiet_hours_enabled" value="1" x-model="quietOn" @change="touch()" @checked($quiet['on']) style="width:16px;height:16px;accent-color:var(--vy-accent)">
                    <span style="font-weight:600;font-size:13.5px;color:var(--vy-ink)">{{ __('livewire/owner/notification-preferences.quiet_hours') }}</span>
                </label>
                <p style="font-size:11.5px;color:var(--vy-muted);margin:6px 0 10px">{{ __('livewire/owner/notification-preferences.quiet_hours_note') }}</p>
                <div x-show="quietOn" x-cloak class="vy-nt-times">
                    <label style="font-size:12px;color:var(--vy-muted)">{{ __('livewire/owner/notification-preferences.quiet_from') }} <input type="time" name="quiet_start" value="{{ $quiet['start'] }}" @change="touch()" style="padding:5px 8px;border-radius:8px;border:1px solid rgba(120,70,40,.18)"></label>
                    <label style="font-size:12px;color:var(--vy-muted)">{{ __('livewire/owner/notification-preferences.quiet_to') }} <input type="time" name="quiet_end" value="{{ $quiet['end'] }}" @change="touch()" style="padding:5px 8px;border-radius:8px;border:1px solid rgba(120,70,40,.18)"></label>
                </div>
            </div>

            {{-- ══ SAVE ══ --}}
            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px">
                <span style="font-size:12px;margin-right:auto" :style="{ color: saveTextColor }" x-text="saveText">{{ __('livewire/owner/notification-preferences.all_saved') }}</span>
                <button type="submit" style="padding:11px 22px;border-radius:30px;background:linear-gradient(140deg,#E8703A,#C2410C);border:none;color:#fff;font-family:var(--vy-body,Inter),sans-serif;font-size:13px;font-weight:500;cursor:pointer;box-shadow:0 6px 18px rgba(194,65,12,.35)">{{ __('common.save_changes') }}</button>
            </div>
        </form>

        {{-- ══ TOAST (on a real save — the PRG flash) ══ --}}
        <div x-show="toast" x-cloak x-transition.opacity.duration.200ms class="vy-nt-toast" @click.outside="hideToast()">
            <span style="width:34px;height:34px;border-radius:10px;background:rgba(31,138,91,.14);color:#1F7A50;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            </span>
            <span style="min-width:0">
                <span style="display:block;font-size:13px;font-weight:600;color:var(--vy-ink)">{{ __('livewire/owner/notification-preferences.toast_title') }}</span>
                <span style="display:block;font-size:11.5px;color:var(--vy-muted);margin-top:1px">{{ __('livewire/owner/notification-preferences.toast_body') }}</span>
            </span>
            <button type="button" @click="hideToast()" aria-label="{{ __('livewire/owner/notification-preferences.dismiss') }}" style="width:26px;height:26px;border-radius:50%;background:rgba(120,70,40,.07);border:none;color:var(--vy-muted);cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12"/><path d="M18 6 6 18"/></svg>
            </button>
        </div>
    </div>

    {{-- The page's component (CSP: the logic lives here, in a nonce'd script; the attributes above only name it) --}}
    <script @nonce>
        document.addEventListener('alpine:init', () => {
            const boot = JSON.parse(document.getElementById('vy-owner-prefs-data').textContent);
            const ON = 'border:1px solid transparent;background:linear-gradient(140deg,#E8703A,#C2410C);';
            const OFF = 'border:1px solid rgba(120,70,40,.2);background:rgba(255,255,255,.7);';
            Alpine.data('vyOwnerPrefs', () => ({
                emailOn: true,
                dirty: false,
                toast: boot.toast,
                quietOn: boot.quietOn,
                em: { ...boot.em },
                pu: { ...boot.pu },
                init() { if (this.toast) { setTimeout(() => { this.toast = false; }, 3500); } },
                touch() { this.dirty = true; },
                hideToast() { this.toast = false; },
                toggleEmail() { this.emailOn = !this.emailOn; this.touch(); },
                get emailOff() { return !this.emailOn; },
                get emailPressed() { return this.emailOn ? 'true' : 'false'; },
                get emailSwitchStyle() { return this.emailOn ? 'background:linear-gradient(140deg,#E8703A,#C2410C)' : 'background:rgba(120,70,40,.18)'; },
                get emailKnobStyle() { return this.emailOn ? 'left:19px' : 'left:3px'; },
                // ⚠️ bound as an OBJECT ({ color: … }), never a string: the header also wears a fixed style, and a string :style REPLACES it (A10)
                get emailHeadColor() { return this.emailOn ? 'var(--vy-accent-text)' : 'var(--vy-muted)'; },
                emailCellOn(key) { return this.emailOn && this.em[key] === true; },
                emailValue(key) { return this.emailCellOn(key) ? '1' : ''; },
                toggleEmailCell(key) { if (!this.emailOn) return; this.em[key] = !this.em[key]; this.touch(); },
                emailCellStyle(key) { return (this.emailCellOn(key) ? ON : OFF) + (this.emailOn ? 'cursor:pointer' : 'cursor:not-allowed'); },
                emailTickStyle(key) { return this.emailCellOn(key) ? 'opacity:1' : 'opacity:0'; },
                pushValue(key) { return this.pu[key] === true ? '1' : ''; },
                pushPressed(key) { return this.pu[key] === true ? 'true' : 'false'; },
                togglePushCell(key) { this.pu[key] = !this.pu[key]; this.touch(); },
                pushCellStyle(key) { return (this.pu[key] === true ? ON : OFF) + 'cursor:pointer'; },
                pushTickStyle(key) { return this.pu[key] === true ? 'opacity:1' : 'opacity:0'; },
                get saveText() { return this.dirty ? boot.unsaved : boot.saved; },
                get saveTextColor() { return this.dirty ? '#B4400F' : 'var(--vy-muted)'; },   // bound as an object, for the same reason
            }));
        });
    </script>
    @if ($pushBoot !== null)
        <x-push.script :boot="$pushBoot" />
    @endif
</x-owner.shell>
