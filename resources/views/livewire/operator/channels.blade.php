{{-- Operator Channels — the OTA channel manager (Release 2 · C). Tenant-scoped, the person's properties only; Pro-gated.
     REAL, and honest about every state (see OperatorChannels): Channex not set up → said, no control pretends; per property →
     connect / connecting / connected (what is mapped, when everything was last sent, its OTAs with on/off) / failed (the reason).
     The four OTAs' booking counts are real (`reservations.ota_name`); "mapped" is said only of real mappings (#37); no figure
     Channex did not give (#39). Needs attention = the open overbooking conflicts + bookings that could not be imported (VY-19).
     Every control is a plain form (POST, CSRF), gated on the route and hidden here without the permission. --}}
<div>
    <x-operator.shell active="channels" :title="__('livewire/operator/channels.page_title')" :viewer="$viewer">

        @if (session('channels_notice'))
            <div class="vy-flash is-ok vy-fade" role="status">{{ session('channels_notice') }}</div>
        @endif
        @if (session('channels_error'))
            <div class="vy-flash is-err vy-fade" role="alert">{{ session('channels_error') }}</div>
        @endif
        @if (session('channels_link'))
            {{-- single use, 15 minutes: shown once, from the redirect that made it --}}
            <div class="vy-flash is-ok vy-fade" role="status">
                <span>{{ __('livewire/operator/channels.link_ready') }}</span>
                <a class="vy-btn vy-btn--accent vyo-sm" href="{{ session('channels_link') }}" target="_blank" rel="noopener noreferrer">{{ __('livewire/operator/channels.link_open') }}</a>
            </div>
        @endif

        {{-- Header --}}
        <div class="vy-rack-toolbar vy-fade">
            <div class="vy-left">
                <span class="vy-range" style="font-weight:600">{{ __('livewire/operator/channels.heading') }}</span>
            </div>
            @if ($channex['ready'] && $canManage && $stats['connected'] < $stats['property_count'])
                <div class="vy-right">
                    <button type="button" class="vy-btn vy-btn--accent" data-scroll-to="vy-connect-panel">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                        {{ __('livewire/operator/channels.connect_property_button') }}
                    </button>
                </div>
            @endif
        </div>

        {{-- Where the connection stands — said plainly, never a pretend "synced" --}}
        @if (! $channex['ready'])
            <section class="vy-card vy-fade" style="border-left:3px solid var(--vy-amber);margin-bottom:16px">
                <div class="vy-eyebrow" style="color:var(--vy-amber)">{{ __('livewire/operator/channels.off_eyebrow') }}</div>
                <p style="font-size:13.5px;color:var(--vy-ink);margin:6px 0 0;line-height:1.55">{{ __('livewire/operator/channels.off_body') }}</p>
            </section>
        @elseif ($channex['practice'])
            <section class="vy-card vy-fade" style="border-left:3px solid var(--vy-amber);margin-bottom:16px">
                <div class="vy-eyebrow" style="color:var(--vy-amber)">{{ __('livewire/operator/channels.practice_eyebrow') }}</div>
                <p style="font-size:13.5px;color:var(--vy-ink);margin:6px 0 0;line-height:1.55">{{ __('livewire/operator/channels.practice_body') }}</p>
            </section>
        @elseif ($channex['mode'] === 'staging')
            <section class="vy-card vy-fade" style="border-left:3px solid var(--vy-amber);margin-bottom:16px">
                <div class="vy-eyebrow" style="color:var(--vy-amber)">{{ __('livewire/operator/channels.staging_eyebrow') }}</div>
                <p style="font-size:13.5px;color:var(--vy-ink);margin:6px 0 0;line-height:1.55">{{ __('livewire/operator/channels.staging_body') }}</p>
            </section>
        @endif

        {{-- Stats row (REAL) --}}
        <div class="vy-dash-kpis vy-dash-kpis--3 vy-fade" style="margin-bottom:18px">
            <div class="vy-dash-kpi">
                <div class="vy-dk-label">{{ __('livewire/operator/channels.ota_bookings_month', ['month' => $monthLabel]) }}</div>
                <div class="vy-dk-val">{{ $stats['ota_bookings'] }}</div>
                <div class="vy-dk-sub">{{ __('livewire/operator/channels.of_total', ['total' => $stats['total_bookings']]) }}</div>
            </div>
            <div class="vy-dash-kpi">
                <div class="vy-dk-label">{{ __('livewire/operator/channels.direct_share') }}</div>
                <div class="vy-dk-val">{{ $stats['direct_share'] }}<span class="vy-dk-unit">%</span></div>
                <div class="vy-dk-sub">{{ __('livewire/operator/channels.direct_this_month', ['bookings' => $direct['bookings']]) }}</div>
            </div>
            <div class="vy-dash-kpi">
                <div class="vy-dk-label">{{ __('livewire/operator/channels.properties_connected') }}</div>
                <div class="vy-dk-val">{{ $stats['connected'] }}<span class="vy-dk-unit">/{{ $stats['property_count'] }}</span></div>
                <div class="vy-dk-sub">{{ __('livewire/operator/channels.through_channex') }}</div>
            </div>
        </div>

        <div class="vy-dash-cols">
            <div class="vy-stack">
                {{-- The channels: Direct + the four OTAs, each with where it is on and its REAL bookings this month --}}
                <div class="vy-card">
                    <h2 class="vy-card-title" style="margin-bottom:12px">{{ __('livewire/operator/channels.channels_title') }}</h2>

                    <div class="vy-chan-item">
                        <span class="vy-chan-badge" style="background:var(--vy-grad)">D</span>
                        <div style="flex:1;min-width:0">
                            <div class="vy-chan-name">{{ __('livewire/operator/channels.direct_name') }} <span class="vy-chan-status is-synced" style="margin-left:6px"><span class="vy-dot"></span>{{ __('livewire/operator/channels.live') }}</span></div>
                            <div class="vy-chan-sub">{{ __('livewire/operator/channels.direct_sub') }}</div>
                        </div>
                        <div style="text-align:right">
                            <div class="vy-chan-count">{{ $direct['bookings'] }}</div>
                            <div class="vy-chan-count-sub">{{ __('livewire/operator/channels.bookings_month', ['month' => $monthLabel]) }}</div>
                        </div>
                    </div>

                    @foreach ($otas as $ota)
                        <div class="vy-chan-item" data-ota="{{ $ota['code'] }}">
                            <span class="vy-chan-badge">{{ mb_substr($ota['name'], 0, 1) }}</span>
                            <div style="flex:1;min-width:0">
                                <div class="vy-chan-name">
                                    {{ $ota['name'] }}
                                    @if ($ota['on'] > 0)
                                        <span class="vy-chan-status is-synced" style="margin-left:6px"><span class="vy-dot"></span>{{ trans_choice('livewire/operator/channels.ota_on_at', $ota['on'], ['count' => $ota['on']]) }}</span>
                                    @elseif ($ota['off'] > 0)
                                        <span class="vy-chan-status is-off" style="margin-left:6px"><span class="vy-dot"></span>{{ __('livewire/operator/channels.ota_added_off') }}</span>
                                    @else
                                        <span class="vy-chan-status is-off" style="margin-left:6px"><span class="vy-dot"></span>{{ __('livewire/operator/channels.ota_not_added') }}</span>
                                    @endif
                                </div>
                                <div class="vy-chan-sub">
                                    @if ($ota['on'] > 0)
                                        {{ __('livewire/operator/channels.ota_on_sub') }}
                                    @elseif (! $channex['ready'])
                                        {{ __('livewire/operator/channels.ota_wait_sub') }}
                                    @else
                                        {{ __('livewire/operator/channels.ota_add_sub') }}
                                    @endif
                                </div>
                            </div>
                            <div style="text-align:right">
                                <div class="vy-chan-count">{{ $ota['bookings'] }}</div>
                                <div class="vy-chan-count-sub">{{ __('livewire/operator/channels.bookings_month', ['month' => $monthLabel]) }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Each property's Channex connection --}}
                <div class="vy-card" id="vy-connect-panel">
                    <h2 class="vy-card-title" style="margin-bottom:8px">{{ __('livewire/operator/channels.properties_title') }}</h2>
                    <p class="vy-chan-sub" style="margin:0 0 10px;font-size:13px;line-height:1.5">{{ __('livewire/operator/channels.properties_intro') }}</p>

                    @forelse ($properties as $p)
                        <div class="vy-chx-prop" data-property-state="{{ $p['state'] }}">
                            <div class="vy-chx-head">
                                <div class="vy-chan-name">{{ $p['name'] }}</div>
                                @switch ($p['state'])
                                    @case ('connected')
                                        <span class="vy-chan-status is-synced"><span class="vy-dot"></span>{{ __('livewire/operator/channels.state_connected') }}</span>
                                        @break
                                    @case ('connecting')
                                        <span class="vy-chan-status is-pending"><span class="vy-dot"></span>{{ __('livewire/operator/channels.state_connecting') }}</span>
                                        @break
                                    @case ('connect_failed')
                                    @case ('error')
                                        <span class="vy-chan-status is-error"><span class="vy-dot"></span>{{ __('livewire/operator/channels.state_needs_attention') }}</span>
                                        @break
                                    @default
                                        <span class="vy-chan-status is-off"><span class="vy-dot"></span>{{ __('livewire/operator/channels.state_not_connected') }}</span>
                                @endswitch
                            </div>

                            @if ($p['state'] === 'connected')
                                @php $c = $p['channel']; @endphp
                                <div class="vy-chx-line">
                                    {{ trans_choice('livewire/operator/channels.mapped_room_types', $c['room_types'], ['count' => $c['room_types']]) }} ·
                                    {{ trans_choice('livewire/operator/channels.mapped_rate_plans', $c['rate_plans'], ['count' => $c['rate_plans']]) }}
                                </div>
                                <div class="vy-chx-line">
                                    {{ $c['full_sync_at'] ? __('livewire/operator/channels.full_sync_at', ['time' => $c['full_sync_at']]) : __('livewire/operator/channels.full_sync_never') }}
                                    @if ($c['last_booking_at']) · {{ __('livewire/operator/channels.last_booking_at', ['time' => $c['last_booking_at']]) }} @endif
                                </div>
                                @if ($c['error'])
                                    <div class="vy-chx-line is-err">{{ __('livewire/operator/channels.channex_reported', ['problem' => $c['error']]) }}</div>
                                @endif

                                <div class="vy-chx-otas">
                                    @forelse ($c['otas'] as $o)
                                        <div class="vy-chx-ota">
                                            <span>{{ $o['name'] }}
                                                @if ($o['active'])
                                                    <span class="vy-chan-status is-synced" style="margin-left:6px"><span class="vy-dot"></span>{{ __('livewire/operator/channels.ota_on') }}</span>
                                                @else
                                                    <span class="vy-chan-status is-off" style="margin-left:6px"><span class="vy-dot"></span>{{ __('livewire/operator/channels.ota_off') }}</span>
                                                @endif
                                            </span>
                                            @if ($canManage && $channex['ready'])
                                                <form method="POST" action="{{ route('app.channels.ota', $c['id']) }}"
                                                      @if ($o['active']) data-confirm-text="{{ __('livewire/operator/channels.ota_off_confirm', ['channel' => $o['name']]) }}" @endif>
                                                    @csrf
                                                    <input type="hidden" name="ota_id" value="{{ $o['id'] }}">
                                                    <input type="hidden" name="active" value="{{ $o['active'] ? 0 : 1 }}">
                                                    <button type="submit" class="vy-btn vy-btn--ghost vyo-sm">{{ $o['active'] ? __('livewire/operator/channels.ota_switch_off') : __('livewire/operator/channels.ota_switch_on') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    @empty
                                        <div class="vy-chx-ota"><span class="vy-chx-line" style="margin:0">{{ $c['otas_read'] ? __('livewire/operator/channels.no_otas_yet') : __('livewire/operator/channels.otas_not_read') }}</span></div>
                                    @endforelse
                                </div>

                                @if ($canManage && $channex['ready'])
                                    <div class="vy-chx-actions">
                                        <form method="POST" action="{{ route('app.channels.link', $c['id']) }}">
                                            @csrf
                                            <button type="submit" class="vy-btn vy-btn--accent vyo-sm">{{ __('livewire/operator/channels.open_channel_setup') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('app.channels.refresh', $c['id']) }}">
                                            @csrf
                                            <button type="submit" class="vy-btn vy-btn--ghost vyo-sm">{{ __('livewire/operator/channels.read_list_again') }}</button>
                                        </form>
                                        @if ($c['full_sync_allowed'])
                                            <form method="POST" action="{{ route('app.channels.sync', $c['id']) }}">
                                                @csrf
                                                <button type="submit" class="vy-btn vy-btn--ghost vyo-sm">{{ __('livewire/operator/channels.send_everything') }}</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('app.channels.disconnect', $c['id']) }}"
                                              data-confirm-text="{{ __('livewire/operator/channels.disconnect_confirm', ['property' => $p['name']]) }}">
                                            @csrf
                                            <button type="submit" class="vy-btn vy-btn--ghost vyo-sm is-danger">{{ __('livewire/operator/channels.disconnect') }}</button>
                                        </form>
                                    </div>
                                    <div class="vy-chx-line">{{ __('livewire/operator/channels.channel_setup_note') }}</div>
                                @endif
                            @elseif ($p['state'] === 'connecting')
                                <div class="vy-chx-line">{{ __('livewire/operator/channels.connecting_note') }}</div>
                            @else
                                @if ($p['channel'] && $p['channel']['error'])
                                    <div class="vy-chx-line is-err">{{ __('livewire/operator/channels.connect_failed', ['reason' => $p['channel']['error']]) }}</div>
                                @endif
                                @if ($canManage && $channex['ready'])
                                    <div class="vy-chx-actions">
                                        <form method="POST" action="{{ route('app.channels.connect', $p['id']) }}"
                                              data-confirm-text="{{ __('livewire/operator/channels.connect_confirm', ['property' => $p['name']]) }}">
                                            @csrf
                                            <button type="submit" class="vy-btn vy-btn--accent vyo-sm">{{ in_array($p['state'], ['connect_failed', 'error'], true) ? __('livewire/operator/channels.try_again') : __('livewire/operator/channels.connect_to_channex') }}</button>
                                        </form>
                                    </div>
                                    <div class="vy-chx-line">{{ __('livewire/operator/channels.connect_explainer') }}</div>
                                @endif
                            @endif
                        </div>
                    @empty
                        <div class="vy-empty" style="padding:18px 12px">{{ __('livewire/operator/channels.no_properties') }}</div>
                    @endforelse
                </div>
            </div>

            {{-- Right rail --}}
            <div class="vy-stack">
                {{-- VY-19 — what needs a person: a channel booking with no room, a booking that could not be imported --}}
                <div class="vy-card" id="vy-conflicts">
                    <h2 class="vy-card-title" style="margin-bottom:8px">{{ __('livewire/operator/channels.attention_title') }}</h2>
                    @forelse ($conflicts as $k)
                        <div class="vy-chx-attn" data-conflict="{{ $k['id'] }}">
                            <div class="vy-chx-attn-title">
                                {{ __('livewire/operator/channels.conflict_title', ['guest' => $k['guest']]) }}
                                · <a href="{{ route('app.reservations.show', $k['reservation_id']) }}">{{ $k['reference'] }}</a>
                            </div>
                            <div class="vy-chx-line">{{ $k['channel'] }} · {{ $k['property'] }} · {{ $k['room_type'] }} · {{ $k['dates'] }}</div>
                            @if ($canAssign)
                                @if ($k['units'] !== [])
                                    <form method="POST" action="{{ route('app.channels.conflicts.seat', $k['id']) }}">
                                        @csrf
                                        <label class="vy-sr-only" for="vy-seat-{{ $k['id'] }}">{{ __('livewire/operator/channels.seat_label') }}</label>
                                        <select id="vy-seat-{{ $k['id'] }}" name="unit_id" required>
                                            @foreach ($k['units'] as $u)
                                                <option value="{{ $u['id'] }}">{{ $u['label'] }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="vy-btn vy-btn--accent vyo-sm">{{ __('livewire/operator/channels.seat_button') }}</button>
                                    </form>
                                @else
                                    <div class="vy-chx-line">{{ __('livewire/operator/channels.no_unit_free') }}</div>
                                @endif
                                <form method="POST" action="{{ route('app.channels.conflicts.settle', $k['id']) }}">
                                    @csrf
                                    <label class="vy-sr-only" for="vy-settle-{{ $k['id'] }}">{{ __('livewire/operator/channels.settle_label') }}</label>
                                    <select id="vy-settle-{{ $k['id'] }}" name="resolution" required>
                                        @foreach ($settlements as $s)
                                            <option value="{{ $s }}">{{ match ($s) { 'moved' => __('livewire/operator/channels.settle_moved'), 'cancelled_external' => __('livewire/operator/channels.settle_cancelled_external'), default => __('livewire/operator/channels.settle_other') } }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="vy-btn vy-btn--ghost vyo-sm">{{ __('livewire/operator/channels.settle_button') }}</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        @if ($failedImports === [])
                            <div class="vy-empty" style="padding:16px 12px">{{ __('livewire/operator/channels.nothing_needs_attention') }}</div>
                        @endif
                    @endforelse
                    @foreach ($failedImports as $f)
                        <div class="vy-chx-attn" data-failed-import="{{ $f['id'] }}">
                            <div class="vy-chx-attn-title">{{ __('livewire/operator/channels.import_failed_title') }}</div>
                            <div class="vy-chx-line">{{ $f['property'] }} · {{ $f['when'] }}</div>
                            @if ($f['error'] !== '')
                                <div class="vy-chx-line is-err">{{ $f['error'] }}</div>
                            @endif
                            @if ($canManage)
                                <form method="POST" action="{{ route('app.channels.retry', $f['id']) }}">
                                    @csrf
                                    <button type="submit" class="vy-btn vy-btn--ghost vyo-sm">{{ __('livewire/operator/channels.try_again') }}</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- Booking mix (REAL by source) --}}
                <div class="vy-card">
                    <h2 class="vy-card-title" style="margin-bottom:10px">{{ __('livewire/operator/channels.booking_mix_month', ['month' => $monthLabel]) }}</h2>
                    @forelse ($bookingMix as $m)
                        <div class="vy-mini-row">
                            <span class="vy-mini-k">{{ $m['label'] }}</span>
                            <span class="vy-mini-v">{{ $m['count'] }} · {{ $m['share'] }}%</span>
                        </div>
                    @empty
                        <div class="vy-empty" style="padding:16px 12px">{{ __('livewire/operator/channels.no_bookings_month') }}</div>
                    @endforelse
                    <div class="vy-chan-sub" style="margin-top:10px">{{ __('livewire/operator/channels.booking_mix_note') }}</div>
                </div>

                {{-- Sync activity (the real sync jobs) --}}
                <div class="vy-card">
                    <h2 class="vy-card-title" style="margin-bottom:8px">{{ __('livewire/operator/channels.sync_activity') }}</h2>
                    @forelse ($activity as $a)
                        <div class="vy-mini-row">
                            <span class="vy-mini-k">{{ $a['label'] }} @if ($a['property'] !== '') · {{ $a['property'] }} @endif</span>
                            <span class="vy-chan-status {{ match ($a['status']) { 'done' => 'is-synced', 'failed' => 'is-error', 'retrying' => 'is-pending', default => 'is-off' } }}" style="white-space:nowrap;flex-shrink:0"><span class="vy-dot"></span>{{ match ($a['status']) { 'done' => __('livewire/operator/channels.activity_done'), 'failed' => __('livewire/operator/channels.activity_failed'), 'retrying' => __('livewire/operator/channels.activity_retrying'), default => __('livewire/operator/channels.activity_waiting') } }} · {{ $a['when'] }}</span>
                        </div>
                    @empty
                        <div class="vy-empty" style="padding:16px 12px">{{ __('livewire/operator/channels.no_sync_activity') }}</div>
                    @endforelse
                </div>
            </div>
        </div>

    </x-operator.shell>
</div>
