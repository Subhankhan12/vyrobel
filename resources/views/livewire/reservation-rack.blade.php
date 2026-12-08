{{-- Operator Calendar — reservation rack / timeline grid (design pass · Operator Screen 1).
     Styled on the shared Vyrobel design system via <x-operator.shell>. All data is REAL and
     tenant-scoped (availability from AvailabilityService; bars from active reservation_unit lines).
     Presentation only — this view READS, it never mutates inventory. --}}
<div class="vy-cal">
    <x-operator.shell active="calendar" :title="__('livewire/reservation-rack.page_title')"
        :subtitle="$property['name'] ?? __('livewire/reservation-rack.no_property_yet')" :viewer="$viewer">

        {{-- Toolbar: REAL window navigation (GET links, RMB-safe) + honest NO-BACKEND affordances --}}
        <div class="vy-rack-toolbar vy-fade">
            <div class="vy-left">
                <a class="vy-icobtn" href="?start={{ $window['prev'] }}&days={{ $window['selected_days'] }}{{ $window['rt_q'] }}" aria-label="{{ trans_choice('livewire/reservation-rack.previous_nights', $window['days'], ['count' => $window['days']]) }}" title="{{ trans_choice('livewire/reservation-rack.previous_nights', $window['days'], ['count' => $window['days']]) }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg>
                </a>
                <span class="vy-range">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16v14H4zM4 10h16M8 3v4M16 3v4"/></svg>
                    {{ $window['label'] }}
                </span>
                <a class="vy-icobtn" href="?start={{ $window['next'] }}&days={{ $window['selected_days'] }}{{ $window['rt_q'] }}" aria-label="{{ trans_choice('livewire/reservation-rack.next_nights', $window['days'], ['count' => $window['days']]) }}" title="{{ trans_choice('livewire/reservation-rack.next_nights', $window['days'], ['count' => $window['days']]) }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
                </a>
                <a class="vy-pill" href="?start={{ $window['today'] }}&days={{ $window['selected_days'] }}{{ $window['rt_q'] }}">{{ __('common.today') }}</a>
            </div>
            <div class="vy-right">
                {{-- #104 GATE 3d — view-range switcher (7 / 14 / 30 nights), preserving the current window
                     start. The design places it in the right-hand control group as a segmented pill. --}}
                <span class="vy-seg-range" role="group" aria-label="{{ __('livewire/reservation-rack.nights_in_view') }}">
                    @foreach ($window['ranges'] as $d)
                        <a class="vy-seg-btn @if ($window['selected_days'] === $d) is-on @endif"
                           @if ($window['selected_days'] === $d) aria-current="true" @endif
                           href="?start={{ $window['start'] }}&days={{ $d }}{{ $window['rt_q'] }}">{{ __('livewire/reservation-rack.range_short', ['nights' => $d]) }}</a>
                    @endforeach
                </span>
                {{-- REAL room-type filter (GET; RMB-safe) --}}
                @if (! empty($roomTypeOptions))
                    <form method="GET" class="vy-rack-filter">
                        <input type="hidden" name="start" value="{{ $window['start'] }}">
                        <input type="hidden" name="days" value="{{ $window['selected_days'] }}">
                        <svg class="vy-rack-filter-ico" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
                        <select name="rt" class="vy-propsw-select" data-autosubmit aria-label="{{ __('livewire/reservation-rack.filter_by_room_type') }}">
                            <option value="">{{ __('livewire/reservation-rack.all_room_types') }}</option>
                            @foreach ($roomTypeOptions as $opt)
                                <option value="{{ $opt['id'] }}" @selected($filterRt === $opt['id'])>{{ $opt['name'] }}</option>
                            @endforeach
                        </select>
                    </form>
                @endif
                {{-- NEW RESERVATION — hidden when the workspace is read-only (writes are off when paused).
                     ⚠️ OPERATOR FIX 1 (audit Finding 2) — ALSO gated on `reservations.create`, the permission
                     its target route requires. It was `! $readOnly` only, so a role without the permission was
                     offered a button that 403s. The same control on `/app/reservations` is already
                     permission-wrapped already — this reuses that sibling's gate (#30, §N.8f). --}}
                @if (! $readOnly)
                    @can('reservations.create')
                    <a class="vy-btn vy-btn--accent" href="?start={{ $window['start'] }}&days={{ $window['selected_days'] }}{{ $window['rt_q'] }}&new=1">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                        {{ __('livewire/reservation-rack.new_reservation') }}
                    </a>
                    @endcan
                @endif
            </div>
        </div>

        @php
            $notice = session('new_reservation_notice') ?? session('folio_notice') ?? session('group_notice');
            // a price set or a season applied from the dialog says so INSIDE it — here only when it is not open (a paused workspace)
            $dialogSaid = $newRes['open'] ? null : ($dialogError ?? $dialogOk);
        @endphp
        @if ($notice)
            {{-- ⚠️ 2026-10-04 — a REFUSED move was this same quiet status line as one that worked; now an alert --}}
            <div class="vy-flash{{ $refused ? ' is-err' : '' }} vy-rack-notice vy-fade" role="{{ $refused ? 'alert' : 'status' }}">{{ $notice }}@if ($created !== null && $canOpenReservations) <a class="vy-rnr-link" href="{{ route('app.reservations.show', $created) }}">{{ __('livewire/reservation-rack.open_it') }}</a>@endif</div>
            @if ($created !== null)
                {{-- a booking made from the dialog: the guest's name it kept in the tab (for a refusal to bring back) dies with it --}}
                <script @nonce>try { sessionStorage.removeItem('vyrobel:rack-new-reservation:guest'); } catch (e) {}</script>
            @endif
        @endif
        @if ($dialogSaid !== null)
            <div class="vy-flash {{ $dialogError !== null ? 'is-err' : 'is-ok' }} vy-rack-notice vy-fade" role="{{ $dialogError !== null ? 'alert' : 'status' }}">{{ $dialogSaid }}</div>
        @endif

        {{-- NEW RESERVATION — the dialog (rebuilt 2026-10-04: `partials/rack-new-reservation`). ⚠️ OPERATOR FIX 1 (audit Finding
             2, extended): the dialog is the real write surface, so it opens only for someone who may book (`reservations.create`,
             the permission its POST requires) in a workspace that is not paused — `?new=1` alone opens nothing. ⚠️ ONE guard, in
             `ReservationRack::newReservation()`: a second `$canBook` here could never change anything, so no test could prove it. --}}
        @if ($newRes['open'])
            @include('livewire.operator.partials.rack-new-reservation')
        @endif

        {{-- ⚠️⚠️ 2026-10-04 (his workspace): "No room types on … yet." and nothing to do about it, while his other property had three
             rooms. Now — for a property with no unit that can take a booking, whatever the reason (the review, L6) — the Units page, and
             the properties that do have rooms (this session's working property only). The grid still shows when it has room types. --}}
        @if ($noRooms !== null)
            <div class="vy-card vy-fade{{ count($rows) > 0 ? ' vy-rack-norooms' : '' }}">
                <div class="vy-rack-empty">
                    <strong>{{ $noRooms['title'] }}</strong>
                    <span>{{ $noRooms['line'] }}</span>
                    <a class="vy-btn vy-btn--ghost" href="{{ route('app.units') }}">{{ __('livewire/reservation-rack.go_to_units') }}</a>
                </div>
                @if ($elsewhere !== [])
                    <form method="POST" action="{{ route('app.property.switch') }}" class="vy-rnr-others vy-rack-others" aria-labelledby="vy-rack-others-h">
                        @csrf
                        <h3 id="vy-rack-others-h" class="vy-rnr-others-h">{{ __('livewire/reservation-rack.open_other_calendar') }}</h3>
                        @foreach ($elsewhere as $__p)
                            <button type="submit" name="property_id" value="{{ $__p['id'] }}" class="vy-rnr-other">
                                <svg class="vy-rnr-other-ico" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/></svg>
                                <span class="vy-rnr-other-name">{{ $__p['name'] }}</span>
                                <span class="vy-rnr-other-rooms">{{ trans_choice('livewire/reservation-rack.rooms', $__p['rooms'], ['count' => $__p['rooms']]) }}</span>
                                <svg class="vy-rnr-other-go" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                            </button>
                        @endforeach
                    </form>
                @endif
            </div>
        @endif

        @if ($property === null)
            <div class="vy-card vy-fade">
                <div class="vy-empty">{{ __('livewire/reservation-rack.no_property_empty') }}</div>
            </div>
        @elseif (count($rows) > 0)
            {{-- ⚠️⚠️ 2026-10-04 (his report — "it is not possible to do reservation"): rooms free and no price on a night cannot be booked,
                 and the strip said "2" either way. The marked nights, and why, said once above the grid. --}}
            @if ($priceNote !== null)
                <p class="vy-rack-pricenote vy-fade" role="note"><span class="vy-rack-pricenote-mark" aria-hidden="true"></span><span>{{ __('livewire/reservation-rack.no_price_note', ['names' => $priceNote['names']]) }}@foreach ($priceNote['seasons'] as $__season) {{ __('livewire/reservation-rack.season_not_applied', ['season' => $__season]) }}@endforeach @if ($canSetPrice && ! $readOnly){!! $canBook ? __('livewire/reservation-rack.set_prices_or_dialog', ['url' => e(route('app.rates'))]) : __('livewire/reservation-rack.set_prices', ['url' => e(route('app.rates'))]) !!}@elseif (! $readOnly) {{ __('livewire/reservation-rack.ask_rates_manager') }}@endif</span></p>
            @endif
            {{-- GATE 5.3 — drag-to-reschedule. A booking bar is draggable; the drop cells (only on ACTIVE unit
                 rows) POST to the certified AssignmentService::reschedule. The drop cell's date is a
                 SERVER-RENDERED string → the server preserves the stay length (no client date math, no
                 toISOString day-shift). The drop layer is click-through except while a drag is in flight. --}}
            <div class="vy-card vy-card--flush vy-fade"
                 x-data="{
                     dragging: false, dragRes: '', dragLine: '',
                     base: @js(url('/app/reservations')), csrf: @js(csrf_token()),
                     start: @js($window['start']), days: @js((string) $window['selected_days']), rt: @js($window['rt']),
                     onStart(e, resId, lineId) { this.dragRes = resId; this.dragLine = lineId; this.dragging = true; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', resId); },
                     onDrop(e, unitId, date) {
                         this.dragging = false;
                         if (! this.dragRes || ! this.dragLine) return;
                         const f = document.createElement('form');
                         f.method = 'POST'; f.action = this.base + '/' + this.dragRes + '/reschedule';
                         const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
                         add('_token', this.csrf); add('reservation_unit_id', this.dragLine);
                         add('new_check_in', date); add('unit_id', unitId);
                         add('return_start', this.start); add('return_days', this.days); if (this.rt) add('return_rt', this.rt);
                         document.body.appendChild(f); f.submit();
                     }
                 }">
                <div class="vy-rack-scroll">
                    {{-- --night-cols inherits to every descendant grid so all night columns stay aligned. --}}
                    <div class="vy-rack" style="--night-cols: repeat({{ $window['days'] }}, minmax(38px, 1fr));">

                        {{-- Date header (REAL window) --}}
                        <div class="vy-rack-flexrow vy-rack-head">
                            <div class="vy-rack-corner vy-rack-labelcol">{{ __('livewire/reservation-rack.room_type') }}</div>
                            <div class="vy-nights">
                                @foreach ($dates as $d)
                                    {{-- The design marks today with a short gradient rule across the top of
                                         the column head. Real comparison against the window's own today. --}}
                                    <div class="vy-day @if ($d['weekend']) is-weekend @endif @if ($d['date'] === $window['today']) is-today @endif @if ($d['past']) is-past @endif">
                                        <div class="vy-day-dow">{{ $d['dow'] }}</div>
                                        <div class="vy-day-num">{{ $d['day'] }}</div>
                                        <div class="vy-day-mon">{{ $d['mon'] }}</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- One group per room type: a header row (sticky label + REAL availability strip),
                             then ONE ROW PER PHYSICAL UNIT (the wireframe's axis) carrying that unit's own
                             bookings + its out-of-order / block periods (hatched). --}}
                        @foreach ($rows as $row)
                            {{-- Room-type header: label + REAL availability per night (AvailabilityService). --}}
                            <div class="vy-rack-flexrow vy-rt-availrow">
                                <div class="vy-rt-label vy-rack-labelcol">
                                    <span class="vy-rt-name">{{ $row['room_type'] }}</span>
                                    <span class="vy-rt-kind">{{ $row['kind_label'] }}</span>
                                    <span class="vy-rt-meta">{{ trans_choice('livewire/reservation-rack.units', $row['units'], ['count' => $row['units']]) }}</span>
                                </div>
                                <div class="vy-nights">
                                    @foreach ($dates as $d)
                                        @php $avail = $row['availability'][$d['date']] ?? 0; $__noPrice = isset($row['no_price'][$d['date']]); $__over = $row['overbooked'][$d['date']] ?? 0; @endphp
                                        {{-- VY-03 — A NIGHT WITH MORE BOOKINGS THAN ROOMS SAYS SO. "Rooms left" is clamped at 0 (you cannot sell −2
                                             rooms), so an overbooked night used to read as a quiet 0. It now shows the excess (−N), in the alert
                                             colour, with the words in its title — from RoomCapacity, the one reading of rooms against bookings. --}}
                                        @if ($__over > 0)
                                            <div class="vy-avail is-zero @if ($d['weekend']) is-weekend @endif @if ($d['past']) is-past @endif" data-overbooked="{{ $__over }}" style="color:#b42318;font-weight:700"
                                                 title="{{ __('livewire/reservation-rack.overbooked_on', ['count' => $__over, 'date' => $d['label']]) }}">−{{ $__over }}</div>
                                        @else
                                        <div class="vy-avail @if ($d['weekend']) is-weekend @endif @if ($d['past']) is-past @endif @if ($avail === 0) is-zero @elseif ($avail === 1) is-tight @endif @if ($__noPrice) is-noprice @endif"
                                             title="{{ $__noPrice ? trans_choice('livewire/reservation-rack.available_on_no_price', $avail, ['count' => $avail, 'date' => $d['label']]) : trans_choice('livewire/reservation-rack.available_on', $avail, ['count' => $avail, 'date' => $d['label']]) }}">{{ $avail }}</div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>

                            {{-- One row per physical unit — its bookings + its OOO/block bars (real inventory_blocks). --}}
                            @foreach ($row['unit_rows'] as $unit)
                                <div class="vy-rack-flexrow vy-unit-row @if ($unit['state'] !== 'active') is-{{ $unit['state'] }} @endif">
                                    <div class="vy-unit-label vy-rack-labelcol">
                                        <span class="vy-unit-code">{{ $unit['code'] }}</span>
                                        @if ($unit['state_label'] !== '')<span class="vy-unit-state state-{{ $unit['state'] }}">{{ $unit['state_label'] }}</span>@endif
                                        @if ($unit['name'] !== $unit['code'])<span class="vy-unit-name">{{ $unit['name'] }}</span>@endif
                                        {{-- D2-1 — the unit's real sleeping capacity, so a booking can be sized against
                                             the row without leaving the rack. Uses the product's EXISTING label, the
                                             "Sleeps N" of the operator Owner-detail unit list and the owner Unit-detail
                                             property row - matched rather than reinvented (§N.8f). Rendered in the row's
                                             existing muted meta register (.vy-unit-name), so it adds a fact without a
                                             new visual language on an already dense row.
                                             ⚠️ OMITTED WHEN THE PAYLOAD SAYS null, which it does for 0. "Sleeps 0"
                                             would assert that the unit sleeps nobody; 0 means nobody recorded a
                                             capacity. Absent is the honest rendering of an unrecorded fact.
                                             ⚠️ This is the UNIT's capacity, never the reservation's party size. --}}
                                        @if ($unit['sleeps'])<span class="vy-unit-name">{{ trans_choice('livewire/reservation-rack.sleeps', $unit['sleeps'], ['count' => $unit['sleeps']]) }}</span>@endif
                                    </div>
                                    <div style="flex: 1; min-width: 0;">
                                        <div class="vy-lane">
                                            <div class="vy-lane-bg">
                                                @foreach ($dates as $d)
                                                    <div class="@if ($d['weekend']) is-weekend @endif"></div>
                                                @endforeach
                                            </div>

                                            {{-- A non-bookable STATE (paused / out-of-service) is DATELESS — a full-window
                                                 band (never a fabricated date-ranged bar). It reconciles the row with the
                                                 header count (which already subtracts these units) and shows WHY it's unbookable. --}}
                                            @if ($unit['state'] !== 'active')
                                                <div class="vy-lane-ooo">
                                                    <span class="vy-ooo vy-ooo--full state-{{ $unit['state'] }}"
                                                          style="grid-column: 1 / span {{ count($dates) }};"
                                                          title="{{ __('livewire/reservation-rack.state_not_accepting', ['state' => $unit['state_label']]) }}">
                                                        <span class="vy-ooo-label">{{ $unit['state_label'] }}</span>
                                                    </span>
                                                </div>
                                            @endif

                                            {{-- OOO / block periods — hatched, below the bookings, REAL inventory_blocks. --}}
                                            @if (! empty($unit['ooo']))
                                                <div class="vy-lane-ooo">
                                                    @foreach ($unit['ooo'] as $blk)
                                                        <span class="vy-ooo ooo-{{ $blk['reason'] }} @if ($blk['clip_start']) is-clip-start @endif @if ($blk['clip_end']) is-clip-end @endif"
                                                              style="grid-column: {{ $blk['offset'] + 1 }} / span {{ $blk['span'] }};"
                                                              title="{{ $blk['label'] }}">
                                                            <span class="vy-ooo-label">{{ $blk['label'] }}</span>
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif

                                            {{-- ⚠️ 2026-10-04 — CLICK AN EMPTY NIGHT TO BOOK IT: one link per night a new booking could start on this
                                                 unit (from the property's today, not under a booking or a block), opening the dialog with this
                                                 unit picked. Under the bars (which stay clickable and draggable); out of the tab order — the
                                                 toolbar's New reservation is the keyboard's way in. Only for someone who may book. --}}
                                            @if ($canBook && $unit['state'] === 'active')
                                                <div class="vy-lane-book" aria-hidden="true">
                                                    @foreach ($dates as $d)
                                                        @if (isset($unit['free_nights'][$d['date']]))
                                                            <a class="vy-lane-book-cell" tabindex="-1" href="?start={{ $window['start'] }}&days={{ $window['selected_days'] }}{{ $window['rt_q'] }}&new=1&ci={{ $d['date'] }}&co={{ $unit['free_nights'][$d['date']] }}&unit={{ $unit['unit_id'] }}" title="{{ __('livewire/reservation-rack.book_unit_from', ['unit' => $unit['code'], 'date' => $d['label']]) }}" aria-label="{{ __('livewire/reservation-rack.book_unit_from', ['unit' => $unit['code'], 'date' => $d['label']]) }}"><span aria-hidden="true">+</span></a>
                                                        @else
                                                            <span class="vy-lane-book-cell is-off" aria-hidden="true"></span>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            @endif

                                            {{-- Drop targets — one per night, only on a BOOKABLE (active) unit row, click-through
                                                 except while a drag is in flight. The date is server-rendered (no client date math). --}}
                                            @if ($canMove && $unit['state'] === 'active')
                                                <div class="vy-lane-drop" :class="dragging ? 'is-dragging' : ''">
                                                    @foreach ($dates as $d)
                                                        <div data-date="{{ $d['date'] }}" @dragover.prevent @drop.prevent="onDrop($event, '{{ $unit['unit_id'] }}', '{{ $d['date'] }}')"></div>
                                                    @endforeach
                                                </div>
                                            @endif

                                            {{-- REAL booking bars for THIS unit (a unit never double-books → no lanes). --}}
                                            <div class="vy-lane-bars">
                                                @foreach ($unit['bars'] as $bar)
                                                    {{-- #104 GATE 3d — the bar links to the reservation detail; GATE 5.3 — it's draggable
                                                         to reschedule (unless the workspace is read-only). --}}
                                                    <a class="vy-bar tone-{{ $bar['tone'] }} @if ($bar['clip_start']) is-clip-start @endif @if ($bar['clip_end']) is-clip-end @endif @if ($canMove) is-draggable @endif"
                                                       @if ($canOpenReservations) href="{{ route('app.reservations.show', $bar['id']) }}" @endif
                                                       @if ($canMove) draggable="true" @dragstart="onStart($event, '{{ $bar['id'] }}', '{{ $bar['line_id'] }}')" @dragend="dragging = false" @endif
                                                       style="grid-column: {{ $bar['offset'] + 1 }} / span {{ $bar['span'] }}; text-decoration: none;"
                                                       title="{{ trans_choice($canMove ? 'livewire/reservation-rack.bar_title_draggable' : 'livewire/reservation-rack.bar_title', $bar['nights'], ['count' => $bar['nights'], 'guest' => $bar['guest'], 'status' => $bar['status_label'], 'source' => $bar['source'], 'ref' => $bar['ref']]) }}">
                                                        <span class="vy-bar-txt">
                                                            <span class="vy-bar-guest">{{ $bar['guest'] }}</span>
                                                            {{-- The design's second line. Status stays as TEXT here, not colour-only:
                                                                 the design encodes status purely by bar colour, which would make the
                                                                 legend the sole key (WCAG 1.4.1). Same two-line shape, still readable. --}}
                                                            <span class="vy-bar-sub">{{ trans_choice('livewire/reservation-rack.bar_sub', $bar['nights'], ['count' => $bar['nights'], 'status' => $bar['status_label']]) }}</span>
                                                        </span>
                                                    </a>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach

                            {{-- Reservations with no unit yet — a real "Unassigned" track (lane-packed; they can overlap). --}}
                            @foreach ($row['unassigned'] as $lane)
                                <div class="vy-rack-flexrow vy-unit-row vy-unit-row--unassigned">
                                    <div class="vy-unit-label vy-rack-labelcol">
                                        <span class="vy-unit-code">{{ __('livewire/reservation-rack.unassigned') }}</span>
                                        @if (! $loop->first)<span class="vy-unit-name">{{ __('livewire/reservation-rack.overflow') }}</span>@endif
                                    </div>
                                    <div style="flex: 1; min-width: 0;">
                                        <div class="vy-lane">
                                            <div class="vy-lane-bg">
                                                @foreach ($dates as $d)
                                                    <div class="@if ($d['weekend']) is-weekend @endif"></div>
                                                @endforeach
                                            </div>
                                            <div class="vy-lane-bars">
                                                @foreach ($lane as $bar)
                                                    <a class="vy-bar tone-{{ $bar['tone'] }} @if ($bar['clip_start']) is-clip-start @endif @if ($bar['clip_end']) is-clip-end @endif"
                                                       @if ($canOpenReservations) href="{{ route('app.reservations.show', $bar['id']) }}" @endif
                                                       style="grid-column: {{ $bar['offset'] + 1 }} / span {{ $bar['span'] }}; text-decoration: none;"
                                                       title="{{ trans_choice('livewire/reservation-rack.bar_title_unassigned', $bar['nights'], ['count' => $bar['nights'], 'guest' => $bar['guest'], 'status' => $bar['status_label'], 'source' => $bar['source'], 'ref' => $bar['ref']]) }}">
                                                        <span class="vy-bar-txt">
                                                            <span class="vy-bar-guest">{{ $bar['guest'] }}</span>
                                                            {{-- The design's second line. Status stays as TEXT here, not colour-only:
                                                                 the design encodes status purely by bar colour, which would make the
                                                                 legend the sole key (WCAG 1.4.1). Same two-line shape, still readable. --}}
                                                            <span class="vy-bar-sub">{{ trans_choice('livewire/reservation-rack.bar_sub', $bar['nights'], ['count' => $bar['nights'], 'status' => $bar['status_label']]) }}</span>
                                                        </span>
                                                    </a>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>

                {{-- Legend (warm status tones — the REAL reservation statuses, no green/red) --}}
                <div style="padding: 16px 22px 20px;">
                    <div class="vy-legend">
                        <span class="vy-legend-item"><span class="vy-legend-swatch tone-confirmed"></span> {{ __('livewire/reservation-rack.legend_confirmed') }}</span>
                        <span class="vy-legend-item"><span class="vy-legend-swatch tone-in-house"></span> {{ __('livewire/reservation-rack.legend_checked_in') }}</span>
                        <span class="vy-legend-item"><span class="vy-legend-swatch tone-departed"></span> {{ __('livewire/reservation-rack.legend_checked_out') }}</span>
                        <span class="vy-legend-item"><span class="vy-legend-swatch tone-pending"></span> {{ __('livewire/reservation-rack.legend_tentative') }}</span>
                        <span class="vy-legend-item"><span class="vy-legend-swatch tone-no-show"></span> {{ __('livewire/reservation-rack.legend_no_show') }}</span>
                        <span class="vy-legend-item"><span class="vy-legend-swatch swatch-ooo"></span> {{ __('livewire/reservation-rack.legend_blocked') }}</span>
                        @if ($priceNote !== null)
                            <span class="vy-legend-item"><span class="vy-legend-swatch swatch-noprice"></span> {{ __('livewire/reservation-rack.legend_no_price') }}</span>
                        @endif
                    </div>
                    {{-- Drag-to-reschedule is LIVE (→ the certified AssignmentService::reschedule, availability
                         locked, no-overlap). Each row is a physical unit; hatched bars are real blocks. --}}
                    {{-- ⚠️ one sentence: inside the old inline-flex note "Drag a booking" sat in one column and the rest in another --}}
                    @if ($canMove)
                        <p class="vy-rack-hint">{!! __('livewire/reservation-rack.hint_drag') !!}@if ($canBook) {{ __('livewire/reservation-rack.hint_click_night') }}@endif {{ __('livewire/reservation-rack.hint_hatched') }}</p>
                    @elseif (! $readOnly)
                        {{-- ⚠️ 2026-10-04 — moving a booking needs `reservations.assign`; this role books (or reads) and does not move --}}
                        <p class="vy-rack-hint">{{ __('livewire/reservation-rack.hint_each_row') }}@if ($canBook) {{ __('livewire/reservation-rack.hint_click_night') }}@endif {{ __('livewire/reservation-rack.hint_hatched') }}</p>
                    @else
                        <p class="vy-rack-hint">{{ __('livewire/reservation-rack.hint_paused') }}</p>
                    @endif
                </div>
            </div>
        @endif

    </x-operator.shell>
</div>
