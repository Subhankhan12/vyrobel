{{-- Operator Reservations LIST (Wave 2 · Sub-gate 1) — every booking in the tenant, styled on the shared
     operator design system via <x-operator.shell>. READ-ONLY: every row links to the built ReservationDetail,
     which is where the real writes live. See App\Livewire\Operator\ReservationsList for the authoritative
     REAL / DERIVED / OMITTED map and the two decisions (ordering · stat-tile scope).

     Honesty map (short form):
       • REAL     — guest name, reference, stay dates, unit (or a genuinely-null assignment → "Unassigned"),
                    source via the shared sourceLabel(), total_minor / balance_minor.
       • DERIVED  — the stage badge + chips (BOTH from the shared ReservationStage — a chip can never drift
                    from the badge it filters on); nights; the three tiles, per currency, never summed across.
       • OMITTED  — the paused-billing banner, the bulk composer + Send, bulk select, the month picker, sort
                    controls, the "Refunded" badge. The component docblock names each and why.
       • PII      — the guest NAME only. Encrypted email/phone are never rendered and never queried.

     VOCABULARY: "Completed" and "Booking.com"/"Expedia"/"Airbnb" are design fictions — neither the status
     enum nor any column holds them. The test asserts their literal ABSENCE from the response, so they must
     not appear ANYWHERE in this file, including in a comment: Blade comments are stripped at compile time
     (so they would hide from the test today) but would leak the moment one became an HTML comment. The full
     triage therefore lives in the component docblock, which never renders at all.

     RAW-BLADE RULE: never write `word@directive` — Blade guards with \B, so a directive whose `@` follows a
     word character ships the RAW SOURCE to the page as ordinary text, invisible to assertSee. Every `@`
     below follows a space, a newline or a tag. --}}
<div class="vy-res">
    <x-operator.shell active="reservations" :title="__('livewire/operator/reservations-list.page_title')" :subtitle="$subtitle" :viewer="$viewer">

        {{-- ── Stat strip — DERIVED. The CURRENT CALENDAR MONTH, keyed on check-in, excluding cancelled and
             no-shows, PER CURRENCY. Each label states its own scope, so the tiles are deliberately NOT
             re-scoped by the chips or the search below — a tile that silently tracked the filter would make
             its own label false. Every figure the design shipped here was a hard-coded constant that did not
             reconcile to its own rows; not one was ported. ─────────────────────────────────────────────── --}}
        <div class="vy-dash-kpis vy-dash-kpis--3 vy-fade">
            <div class="vy-dash-kpi">
                <div class="vy-dk-label">{{ __('livewire/operator/reservations-list.arrivals_this_month') }}</div>
                <div class="vy-dk-val">{{ $stats['count'] }}</div>
                <div class="vy-dk-sub">{{ __('livewire/operator/reservations-list.arrivals_this_month_sub') }}</div>
            </div>

            <div class="vy-dash-kpi">
                <div class="vy-dk-label">{{ __('livewire/operator/reservations-list.booked_value') }}</div>
                @forelse ($stats['booked'] as $line)
                    <div class="vy-dk-val" @if (! $loop->first) style="font-size: 20px;" @endif>{{ $line }}</div>
                @empty
                    {{-- No rows → no currency to render a zero IN. "—" is the honest figure. --}}
                    <div class="vy-dk-val">—</div>
                @endforelse
                <div class="vy-dk-sub">
                    {{ $stats['multi_currency'] ? __('livewire/operator/reservations-list.booked_value_sub_multi') : __('livewire/operator/reservations-list.booked_value_sub') }}
                </div>
            </div>

            <div class="vy-dash-kpi">
                <div class="vy-dk-label">{{ __('livewire/operator/reservations-list.balances_due') }}</div>
                @forelse ($stats['due'] as $line)
                    <div class="vy-dk-val" @if (! $loop->first) style="font-size: 20px;" @endif>{{ $line }}</div>
                @empty
                    <div class="vy-dk-val">—</div>
                @endforelse
                <div class="vy-dk-sub">
                    {{ trans_choice('livewire/operator/reservations-list.folios_owing', $stats['due_count'], ['count' => $stats['due_count']]) }}
                </div>
            </div>
        </div>

        {{-- ── Control row — a GET search (a scoped read must re-run the route middleware, invariant #20) ── --}}
        <div class="vy-rack-toolbar vy-fade" style="margin-top: 22px;">
            <div class="vy-left" style="flex: 1; min-width: 260px;">
                {{-- 2026-12-12 (his report: the text too close to the edge and the icon, a different background once focused or typed in,
                     the icon, text, clear and Search out of line) — the shared search box every other list uses (`.vy-gl-search`: Guests,
                     Owners, Units, Maintenance, Housekeeping): one 40 px pill that turns white AS A WHOLE on focus, the icon a 16 px block
                     centred in the row, 10 px between icon and text, the browser's own clear button switched off for ours, and this page's
                     Search button inside the pill on the right (a GET search — a scoped read re-runs the route middleware, #20). --}}
                <form class="vy-gl-search vy-res-search" method="GET" action="{{ route('app.reservations') }}" role="search">
                    {{-- Searching must not silently drop the active stage. --}}
                    @if ($stage !== null)
                        <input type="hidden" name="stage" value="{{ $stage }}">
                    @endif
                    <svg class="vy-gl-search-ico" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    {{-- The placeholder promises EXACTLY what the query does: reference + guest name. It does not offer email/phone
                         (encrypted — a LIKE would match nothing) or unit (not in this gate's scope). --}}
                    <label class="vy-sr-only" for="vy-res-q">{{ __('livewire/operator/reservations-list.search_label') }}</label>
                    <input id="vy-res-q" class="vy-gl-search-in" type="search" name="q" value="{{ $query }}" maxlength="100" autocomplete="off" spellcheck="false"
                           placeholder="{{ __('livewire/operator/reservations-list.search_placeholder') }}">
                    @if ($query !== '')
                        <a class="vy-gl-clear" href="{{ $stage === null ? route('app.reservations') : route('app.reservations', ['stage' => $stage]) }}" aria-label="{{ __('livewire/operator/reservations-list.clear_search') }}" title="{{ __('livewire/operator/reservations-list.clear_search') }}">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                        </a>
                    @endif
                    <button type="submit" class="vy-btn vy-btn--accent vy-res-search-go">{{ __('common.search') }}</button>
                </form>
            </div>
            <div class="vy-right">
                {{-- Built in Wave 4. Gated on reservations.create (the control, not just the route) so a role
                     that can't create one is never offered the button — no dead-end 403 (the Gate-2 lesson). --}}
                @can('reservations.create')
                    <a class="vy-btn vy-btn--ghost" href="{{ route('app.group-booking') }}" style="margin-right: 8px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        {{ __('livewire/operator/reservations-list.group_booking') }}
                    </a>
                    <a class="vy-btn vy-btn--accent" href="{{ route('app.reservations.create') }}">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                        {{ __('livewire/operator/reservations-list.new_reservation') }}
                    </a>
                @endcan
            </div>
        </div>

        {{-- ── Stage chips — plain GET links. Every label comes from the SHARED ReservationStage::meta(), and
             every count is the REAL count of what clicking it renders (the active search included), so a chip
             can never promise a number the click does not deliver. ─────────────────────────────────────── --}}
        <div class="vy-seg vy-fade" style="margin-bottom: 18px; flex-wrap: wrap;">
            @foreach ($chips as $chip)
                <a class="vy-seg-opt @if ($chip['active']) is-checked @endif"
                   href="{{ $chip['href'] }}"
                   @if ($chip['active']) aria-current="page" @endif>
                    {{ $chip['label'] }}
                    <span class="vy-muted">{{ $chip['count'] }}</span>
                </a>
            @endforeach
        </div>

        @if ($total === 0)
            {{-- Empty state 1 — a genuinely fresh tenant. The design's copy promised OTA brand connectors the
                 product does not have (the real integration is Channex, and its staging checkpoint is still
                 outstanding), so it was rewritten to promise only what exists. --}}
            <div class="vy-card vy-fade">
                <div class="vy-empty">
                    <strong style="display: block; font-size: 15px; color: var(--vy-ink); margin-bottom: 6px;">{{ __('livewire/operator/reservations-list.empty_heading') }}</strong>
                    {{ __('livewire/operator/reservations-list.empty_body') }}
                </div>
            </div>
        @elseif (count($rows) === 0)
            {{-- Empty state 2 — real rows exist, this filter/search matched none. The link clears BOTH, which
                 is what the words say (the design's button said "clear the filters" and cleared only the
                 search, leaving the chip active). --}}
            <div class="vy-card vy-fade">
                <div class="vy-empty">
                    <strong style="display: block; font-size: 15px; color: var(--vy-ink); margin-bottom: 6px;">
                        @if ($query !== '')
                            {{ __('livewire/operator/reservations-list.no_match_query', ['query' => $query]) }}
                        @else
                            {{ __('livewire/operator/reservations-list.no_match_view') }}
                        @endif
                    </strong>
                    <span style="display: block; margin-bottom: 14px;">
                        @if ($stage !== null)
                            {{ trans_choice('livewire/operator/reservations-list.no_match_hint_filter', $total, ['count' => $total]) }}
                        @else
                            {{ trans_choice('livewire/operator/reservations-list.no_match_hint', $total, ['count' => $total]) }}
                        @endif
                    </span>
                    <a class="vy-btn vy-btn--ghost" href="{{ route('app.reservations') }}">{{ __('livewire/operator/reservations-list.clear_search_filters') }}</a>
                </div>
            </div>
        @else
            <div class="vy-card vy-card--flush vy-fade">
                <div class="vy-utable-wrap">
                    <table class="vy-utable">
                        <thead>
                            <tr>
                                <th>{{ __('livewire/operator/reservations-list.col_guest') }}</th>
                                <th>{{ __('livewire/operator/reservations-list.col_stay') }}</th>
                                <th>{{ __('livewire/operator/reservations-list.col_unit') }}</th>
                                <th>{{ __('livewire/operator/reservations-list.col_source') }}</th>
                                <th>{{ __('livewire/operator/reservations-list.col_stage') }}</th>
                                <th style="text-align: right;">{{ __('common.total') }}</th>
                                <th style="text-align: right;">{{ __('livewire/operator/reservations-list.col_balance_due') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>
                                        <div class="vy-fd-guest">
                                            <span class="vy-avatar">{{ $row['initials'] }}</span>
                                            <div>
                                                {{-- The guest NAME only. This is not the contact surface. --}}
                                                <a class="vy-u-code vy-arr-link" href="{{ route('app.reservations.show', $row['id']) }}">{{ $row['guest'] }}</a>
                                                <div class="vy-u-sub">{{ $row['reference'] }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div>{{ $row['check_in'] }} – {{ $row['check_out'] }}</div>
                                        <div class="vy-u-sub">
                                            {{ __('livewire/operator/reservations-list.stay_sub', ['nights' => trans_choice('livewire/operator/reservations-list.nights', $row['nights'], ['count' => $row['nights']]), 'guests' => trans_choice('livewire/operator/reservations-list.guests', $row['guests'], ['count' => $row['guests']])]) }}
                                        </div>
                                    </td>
                                    <td>
                                        @if ($row['unit'] !== null)
                                            <span class="vy-u-code">{{ $row['unit'] }}</span>
                                        @endif
                                        {{-- A real state (reservation_units.unit_id is nullable by design),
                                             not a missing-data placeholder. --}}
                                        @if ($row['unassigned'])
                                            <span class="vy-unassigned">{{ __('livewire/operator/reservations-list.unassigned') }}</span>
                                        @endif
                                        @if ($row['unit'] === null && ! $row['unassigned'])
                                            <span class="vy-muted">—</span>
                                        @endif
                                    </td>
                                    {{-- The real source enum via the shared map. The OTA brand is not modelled
                                         anywhere in the schema, so an OTA booking reads "OTA" — nothing more
                                         specific can be claimed. --}}
                                    <td><span class="vy-muted">{{ $row['source'] }}</span></td>
                                    <td>
                                        <span class="vy-tag tone-{{ $row['stage_meta']['tone'] }}"><span class="vy-dot"></span>{{ $row['stage_meta']['label'] }}</span>
                                        {{-- #104 GATE 3c — REAL "Refunded" pill (payment_status='refunded'). --}}
                                        @if ($row['refunded'])<span class="vy-tag tone-cancelled" style="margin-left:5px;"><span class="vy-dot"></span>{{ __('livewire/operator/reservations-list.refunded') }}</span>@endif
                                    </td>
                                    <td style="text-align: right;"><span class="vy-u-code">{{ $row['total'] }}</span></td>
                                    <td style="text-align: right;">
                                        {{-- balance_minor, kept in sync with the append-only ledger by
                                             FolioService::recompute() — it reconciles to the folio. --}}
                                        @if ($row['has_balance'])
                                            <span class="vy-balance is-due">{{ $row['balance'] }}</span>
                                        @else
                                            <span class="vy-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- WAVE 3 — the realm's shared pager (GET links; carries ?stage=/?q=). It used to sit INSIDE the
                     tbody, where a nav is not allowed: the browser's parser moved it to just BEFORE the table, so a
                     second page drew the pager above the column headers, against the card's left edge. Here it sits
                     under the rows and OUTSIDE the scroller, so on a phone its buttons stay on screen while the
                     720px table scrolls. The flush card has no padding, so this wrapper gives it the footer's 16px. --}}
                @if ($rows->hasPages())
                    <div class="vy-res-pager">
                        <x-pager :paginator="$rows" :label="__('livewire/operator/reservations-list.pager_label')" />
                    </div>
                @endif

                {{-- The ordering claim below is the one this code actually keeps (check-in desc, then ULID
                     desc) — the design claimed "most recent first" and implemented no sort at all. --}}
                <div class="vy-fl-note vy-res-note">{{ $footer }}</div>
            </div>
        @endif

    </x-operator.shell>
</div>
