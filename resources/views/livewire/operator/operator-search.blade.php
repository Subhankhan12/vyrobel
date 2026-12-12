{{-- Operator GLOBAL SEARCH (Phase 1 · Sub-gate 2) — find any reservation / guest / unit / owner. READ view;
     the query rides a GET (?q=) so the tenant-scoped reads never leak (invariant #20). Work is SearchService.
     Guests are searched by NAME (or the deterministic email BLIND INDEX — matching, never displaying); the
     limitation is surfaced, never a silent empty result. Every row is a real record — nothing fabricated.

     ⚠️ #28 — THE PII PERIMETER IS THE WHOLE POINT OF THIS PAGE. Search is the one surface that aggregates
     guests, reservations, owners and units into a single list, so it is the easiest place to widen the
     perimeter by accident. The design's guest row carries `lukas.meyer@mail.com · Munich, Germany`; contact
     PII renders on the Guests CRM ONLY (list + profile) — a search row is NOT a permitted PII surface, so the
     email and the city are REFUSED here. SearchService returns name-only rows by construction; do not add a
     contact field to a row because the design shows one.

     ⚠️ FILTER CHIPS ARE LINKS, NOT A WIRE ACTION. Every chip is a plain GET href carrying q + the other
     filters, so the property/tenant middleware re-runs on each change (#20). Never convert these to
     wire:click — /livewire/update does not run the property-context middleware.

     RAW-BLADE RULE: every `@` follows a space, newline or tag. Alpine uses x-on:/x-model/x-bind (no `@click`). --}}
<div>
    <x-operator.shell active="search" :title="__('livewire/operator/operator-search.title')" :subtitle="__('livewire/operator/operator-search.subtitle')" :viewer="$viewer">

        @php
            // A filter chip's href — carries the current query + every OTHER active filter, so a chip never
            // silently drops the rest of the state. An empty value clears that one key ("Any …").
            $chipUrl = function (string $key, string $value) use ($query, $filters): string {
                $params = array_merge(['q' => $query], $filters);
                if ($value === '') {
                    unset($params[$key]);
                } else {
                    $params[$key] = $value;
                }

                return route('app.search', array_filter($params, fn ($v): bool => $v !== '' && $v !== null));
            };
            // I18N — the words come from the class, keyed by the CODE; a code it does not know keeps the old fallback.
            $statusLabel = fn (string $v): string => $statusLabels[$v] ?? ucfirst(str_replace('_', ' ', $v));
            $sourceLabel = fn (string $v): string => $sourceLabels[$v] ?? ucfirst(str_replace('_', ' ', $v));
        @endphp

        {{-- ── The query bar (GET → drives the scoped search) ──────────────────────────────────────── --}}
        <form method="GET" action="{{ route('app.search') }}" class="vy-fade vys-form" x-data="searchBox()" x-on:submit="remember()">
            {{-- Carry the active filters so a NEW query keeps the filter state (the chips carry q the other way). --}}
            @foreach (['status', 'source', 'occupancy', 'sort'] as $carry)
                @if (($filters[$carry] ?? '') !== '')
                    <input type="hidden" name="{{ $carry }}" value="{{ $filters[$carry] }}">
                @endif
            @endforeach

            <div class="vys-bar">
                <span class="vys-bar-ico" aria-hidden="true">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                </span>
                <input type="text" name="q" class="vys-bar-input" value="{{ $query }}" x-ref="q" autofocus autocomplete="off"
                    aria-label="{{ __('livewire/operator/operator-search.search_aria') }}"
                    placeholder="{{ __('livewire/operator/operator-search.search_placeholder') }}">
                @if ($query !== '')
                    <a class="vys-bar-x" href="{{ route('app.search') }}" aria-label="{{ __('livewire/operator/operator-search.clear_search') }}">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
                    </a>
                @endif
                <button type="submit" class="vy-btn vy-btn--accent vys-bar-go">{{ __('common.search') }}</button>
            </div>

            {{-- DATES — a REAL check-in range. The design's month presets (September / October / Upcoming)
                 are not filter semantics the service computes; the honest control is the range itself. --}}
            <div class="vys-frow">
                <span class="vys-flabel">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                    {{ __('livewire/operator/operator-search.dates') }}
                </span>
                <x-date-field name="from" :value="$filters['from'] ?? ''" :label="__('livewire/operator/operator-search.checkin_from')" :placeholder="__('livewire/operator/operator-search.from')" />
                <span class="vys-dash vy-flip-rtl">→</span>
                <x-date-field name="to" :value="$filters['to'] ?? ''" :label="__('livewire/operator/operator-search.checkin_to')" :placeholder="__('livewire/operator/operator-search.to')" />
            </div>
        </form>

        {{-- STATUS / SOURCE / OCCUPANCY — the design's chip rows. Each chip is a GET link (#20). --}}
        <div class="vys-frow vy-fade">
            <span class="vys-flabel">{{ __('common.status') }}</span>
            <a class="vys-chip @if (($filters['status'] ?? '') === '') is-on @endif" href="{{ $chipUrl('status', '') }}">{{ __('livewire/operator/operator-search.any_status') }}</a>
            @foreach ($statuses as $st)
                <a class="vys-chip @if (($filters['status'] ?? '') === $st) is-on @endif" href="{{ $chipUrl('status', $st) }}">{{ $statusLabel($st) }}</a>
            @endforeach
        </div>
        <div class="vys-frow vy-fade">
            <span class="vys-flabel">{{ __('livewire/operator/operator-search.source') }}</span>
            <a class="vys-chip @if (($filters['source'] ?? '') === '') is-on @endif" href="{{ $chipUrl('source', '') }}">{{ __('livewire/operator/operator-search.any_source') }}</a>
            @foreach ($sources as $sc)
                <a class="vys-chip @if (($filters['source'] ?? '') === $sc) is-on @endif" href="{{ $chipUrl('source', $sc) }}">{{ $sourceLabel($sc) }}</a>
            @endforeach
        </div>
        <div class="vys-frow vy-fade" style="margin-bottom: 14px;">
            <span class="vys-flabel">{{ __('livewire/operator/operator-search.occupancy') }}</span>
            <a class="vys-chip @if (($filters['occupancy'] ?? '') === '') is-on @endif" href="{{ $chipUrl('occupancy', '') }}">{{ __('livewire/operator/operator-search.any_occupancy') }}</a>
            @foreach (['1' => __('livewire/operator/operator-search.occupancy_1'), '2' => __('livewire/operator/operator-search.occupancy_2'), '3plus' => __('livewire/operator/operator-search.occupancy_3plus')] as $val => $lab)
                <a class="vys-chip @if (($filters['occupancy'] ?? '') === (string) $val) is-on @endif" href="{{ $chipUrl('occupancy', (string) $val) }}">{{ $lab }}</a>
            @endforeach
        </div>

        <p class="vys-hint vy-fade">
            {{ __('livewire/operator/operator-search.hint') }}
        </p>

        {{-- ⚠️ Encrypted-contact honesty callout — an email typed by a viewer without guest access. --}}
        @if ($contactNote)
            <div class="vy-card vy-fade" style="border-left: 3px solid var(--vy-amber); margin-bottom: 16px;">
                <div style="font-size: 13px; color: var(--vy-ink);">{!! __('livewire/operator/operator-search.email_needs_guest_access') !!}</div>
            </div>
        @endif

        @unless ($searched)
            {{-- Recent searches (client-side localStorage — REAL, per-browser; nothing is persisted server-side) --}}
            <div x-data="searchBox()" x-init="load()">
                <div class="vy-card vy-fade" style="margin-bottom: 16px;" x-show="recent.length > 0" x-cloak>
                    <div class="vys-cardhead">
                        <span class="vys-cardtitle">{{ __('livewire/operator/operator-search.recent_searches') }}</span>
                        <button type="button" class="vys-textbtn" x-on:click="clear()">{{ __('common.clear') }}</button>
                    </div>
                    <template x-for="t in recent" x-bind:key="t">
                        <a class="vys-recent" x-bind:href="'{{ route('app.search') }}?q=' + $enc(t)">
                            <span class="vys-recent-ico" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                            </span>
                            <span class="vys-recent-t" x-text="t"></span>
                            <span class="vys-chev" aria-hidden="true">↗</span>
                        </a>
                    </template>
                </div>
            </div>

            @if (count($suggested) > 0)
                {{-- Suggested = REAL upcoming arrivals, never a fabricated suggestion (#39). --}}
                <div class="vy-card vy-fade" style="margin-bottom: 16px;">
                    <div class="vys-cardhead"><span class="vys-cardtitle">{{ __('livewire/operator/operator-search.upcoming_arrivals') }}</span></div>
                    @foreach ($suggested as $sug)
                        <a class="vys-row" href="{{ route('app.search', ['q' => $sug['reference']]) }}">
                            <span class="vys-tile" aria-hidden="true">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                            </span>
                            <span class="vys-row-main">
                                <span class="vys-row-title">{{ $sug['guest'] }}</span>
                                <span class="vys-row-sub">{{ $sug['reference'] }}</span>
                            </span>
                            <span class="vys-row-meta"><span class="vys-badge vys-badge--soft">{{ $sug['when'] }}</span><span class="vys-chev" aria-hidden="true">›</span></span>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="vy-card vy-fade vys-empty">{{ __('livewire/operator/operator-search.start_prompt') }}</div>
        @else
            @if ($total === 0)
                <div class="vy-card vy-fade vys-empty">{{ __('livewire/operator/operator-search.no_matches', ['query' => $query]) }}</div>
            @else
                <div x-data="{ tab: 'all' }">
                    {{-- Results header — the design's count line + SORT + clear.
                         ⚠️ "Relevance" is REFUSED: nothing scores relevance here. The three real orders stay. --}}
                    <div class="vys-head vy-fade">
                        <span class="vys-count">{{ trans_choice('livewire/operator/operator-search.results_for', $total, ['count' => $total, 'query' => $query]) }}</span>
                        <span class="vys-headright">
                            <span class="vys-flabel">{{ __('livewire/operator/operator-search.sort') }}</span>
                            <span class="vys-seg">
                                @foreach (['recent' => __('livewire/operator/operator-search.sort_newest'), 'checkin' => __('livewire/operator/operator-search.sort_checkin'), 'reference' => __('livewire/operator/operator-search.sort_reference')] as $val => $lab)
                                    <a class="vys-seg-i @if (($filters['sort'] ?? 'recent') === $val) is-on @endif" href="{{ $chipUrl('sort', $val) }}">{{ $lab }}</a>
                                @endforeach
                            </span>
                            <a class="vys-textbtn" href="{{ route('app.search', ['q' => $query]) }}">{{ __('livewire/operator/operator-search.clear_all_filters') }}</a>
                        </span>
                    </div>

                    {{-- Result-type tabs (client-side filter of the groups already loaded) --}}
                    <div class="vys-tabs vy-fade">
                        @php
                            $tabs = [
                                ['all', __('common.all'), $counts['all']],
                                ['reservations', __('livewire/operator/operator-search.type_reservations'), $counts['reservations']],
                                ['guests', __('livewire/operator/operator-search.type_guests'), $counts['guests']],
                                ['units', __('livewire/operator/operator-search.type_units'), $counts['units']],
                                ['owners', __('livewire/operator/operator-search.type_owners'), $counts['owners']],
                            ];
                        @endphp
                        @foreach ($tabs as [$key, $tabLabel, $n])
                            <button type="button" class="vys-tab" x-bind:class="tab === '{{ $key }}' ? 'is-on' : ''" x-on:click="tab = '{{ $key }}'">
                                {{ $tabLabel }} <span class="vys-tab-n">{{ $n }}</span>
                            </button>
                        @endforeach
                    </div>

                    {{-- Reservations --}}
                    @if ($results['reservations'] !== [])
                        <div class="vy-card vy-fade" style="margin-bottom: 14px;" x-show="tab === 'all' || tab === 'reservations'">
                            <h2 class="vys-group-title">{{ __('livewire/operator/operator-search.type_reservations') }} <span class="vys-group-n">{{ $counts['reservations'] }}</span></h2>
                            @foreach ($results['reservations'] as $r)
                                <a class="vys-row" href="{{ $r['url'] }}">
                                    <span class="vys-tile" aria-hidden="true">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                                    </span>
                                    <span class="vys-row-main">
                                        {{-- NAME only — a reservation row never carries guest contact (#28). --}}
                                        <span class="vys-row-title">{{ $r['guest'] }}</span>
                                        <span class="vys-row-sub">{{ $r['reference'] }} · {{ $sourceLabel($r['source']) }}</span>
                                    </span>
                                    <span class="vys-row-meta">
                                        {{-- Status carries its WORD, never colour alone (1.4.1). --}}
                                        <span class="vys-badge">{{ $statusLabel($r['status']) }}</span>
                                        <span class="vys-chev" aria-hidden="true">›</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Guests — ⚠️ NAME ONLY. The design's email + city are REFUSED here (#28). --}}
                    @if ($results['guests'] !== [])
                        <div class="vy-card vy-fade" style="margin-bottom: 14px;" x-show="tab === 'all' || tab === 'guests'">
                            <h2 class="vys-group-title">{{ __('livewire/operator/operator-search.type_guests') }} <span class="vys-group-n">{{ $counts['guests'] }}</span></h2>
                            @foreach ($results['guests'] as $g)
                                <a class="vys-row" href="{{ $g['url'] }}">
                                    <span class="vys-av">{{ $g['initials'] }}</span>
                                    <span class="vys-row-main">
                                        <span class="vys-row-title">{{ $g['name'] }}</span>
                                    </span>
                                    <span class="vys-row-meta"><span class="vys-badge vys-badge--soft">{{ __('livewire/operator/operator-search.guest_profile_badge') }}</span><span class="vys-chev" aria-hidden="true">›</span></span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Units --}}
                    @if ($results['units'] !== [])
                        <div class="vy-card vy-fade" style="margin-bottom: 14px;" x-show="tab === 'all' || tab === 'units'">
                            <h2 class="vys-group-title">{{ __('livewire/operator/operator-search.type_units') }} <span class="vys-group-n">{{ $counts['units'] }}</span></h2>
                            @foreach ($results['units'] as $u)
                                <a class="vys-row" href="{{ $u['url'] }}">
                                    <span class="vys-tile" aria-hidden="true">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                                    </span>
                                    <span class="vys-row-main">
                                        <span class="vys-row-title">{{ $u['code'] }}</span>
                                        <span class="vys-row-sub">{{ $u['name'] }}</span>
                                    </span>
                                    <span class="vys-row-meta"><span class="vys-badge vys-badge--soft">{{ __('livewire/operator/operator-search.unit_badge') }}</span><span class="vys-chev" aria-hidden="true">›</span></span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Owners — name only; no owner contact and NEVER a bank detail on a search row (#28/#42). --}}
                    @if ($results['owners'] !== [])
                        <div class="vy-card vy-fade" style="margin-bottom: 14px;" x-show="tab === 'all' || tab === 'owners'">
                            <h2 class="vys-group-title">{{ __('livewire/operator/operator-search.type_owners') }} <span class="vys-group-n">{{ $counts['owners'] }}</span></h2>
                            @foreach ($results['owners'] as $o)
                                <a class="vys-row" href="{{ $o['url'] }}">
                                    <span class="vys-av">{{ $o['initials'] }}</span>
                                    <span class="vys-row-main">
                                        <span class="vys-row-title">{{ $o['name'] }}</span>
                                    </span>
                                    <span class="vys-row-meta"><span class="vys-badge vys-badge--soft">{{ __('livewire/operator/operator-search.owner_detail_badge') }}</span><span class="vys-chev" aria-hidden="true">›</span></span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        @endunless

    </x-operator.shell>

    <script @nonce>
        function searchBox() {
            return {
                recent: [],
                load() { try { this.recent = JSON.parse(localStorage.getItem('vy_recent_search') || '[]'); } catch (e) { this.recent = []; } },
                remember() {
                    const q = (this.$refs.q ? this.$refs.q.value : '').trim();
                    if (!q) return;
                    let list = [];
                    try { list = JSON.parse(localStorage.getItem('vy_recent_search') || '[]'); } catch (e) { list = []; }
                    list = [q].concat(list.filter((t) => t !== q)).slice(0, 6);
                    localStorage.setItem('vy_recent_search', JSON.stringify(list));
                },
                clear() { localStorage.removeItem('vy_recent_search'); this.recent = []; },
            };
        }
        // ⚠️ 2026-12-12 (D-VY28-UNSAFE-EVAL) — registered with Alpine: its CSP build cannot reach a plain global function from x-data
        (function (register) { if (window.Alpine && window.Alpine.data) { register(); } document.addEventListener('alpine:init', register); })(function () { window.Alpine.data('searchBox', searchBox); });
    </script>

    <style>
        /* ── The design's single query bar ─────────────────────────────────────────────────────── */
        .vys-bar { display: flex; align-items: center; gap: 10px; background: rgba(255,252,248,.72); border: 1px solid var(--vy-glass-border); border-radius: 999px; padding: 7px 8px 7px 18px; box-shadow: var(--vy-shadow-sm); }
        .vys-bar-ico { color: var(--vy-accent-text); display: flex; flex: none; }
        .vys-bar-input { flex: 1; min-width: 0; border: none; background: transparent; font-family: inherit; font-size: 14.5px; color: var(--vy-ink); padding: 8px 0; outline: none; }
        .vys-bar-input::placeholder { color: var(--vy-faint); }
        .vys-bar-x { display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; color: var(--vy-muted); background: rgba(120,70,40,.07); text-decoration: none; flex: none; }
        .vys-bar-x:hover { color: var(--vy-ink); }
        .vys-bar-go { padding: 9px 20px; flex: none; }

        /* ── Filter rows (chips are LINKS — the GET boundary, #20) ─────────────────────────────── */
        .vys-frow { display: flex; align-items: center; flex-wrap: wrap; gap: 7px; margin-top: 10px; }
        .vys-flabel { display: inline-flex; align-items: center; gap: 5px; font-size: 10.5px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--vy-faint); margin-right: 3px; }
        .vys-chip { border: 1px solid var(--vy-glass-border); background: rgba(255,255,255,.6); border-radius: 999px; padding: 5px 13px; font-size: 12.5px; color: var(--vy-muted); text-decoration: none; }
        .vys-chip:hover { color: var(--vy-accent-text); border-color: var(--vy-accent-border); }
        .vys-chip.is-on { background: var(--vy-grad); color: #fff; border-color: transparent; font-weight: 600; }
        .vys-date { border: 1px solid var(--vy-glass-border); background: rgba(255,255,255,.6); border-radius: 999px; padding: 5px 12px; font-family: inherit; font-size: 12.5px; color: var(--vy-ink); }
        .vys-dash { color: var(--vy-faint); font-size: 12px; }
        /* ⚠️ Same stacking-context fix as Insights: `.vy-fade` leaves a transform on the form and the result rows
           below it (each a stacking context), so the date-field calendar popover's z-index would be trapped and
           the later rows paint over it. Raise the form's context while a picker is open.
           ⚠️ DO NOT write the date-field component's tag name here — Blade compiles a component tag even inside a
           CSS comment, which silently swallows the rest of the file (a render-time parse error). */
        .vys-form { position: relative; }
        .vys-form:has(.vy-df-trigger.is-open) { z-index: 60; }
        .vys-hint { font-size: 11.5px; color: var(--vy-muted); margin: 10px 0 16px; }

        /* ── Results header ────────────────────────────────────────────────────────────────────── */
        .vys-head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
        .vys-count { font-family: var(--vy-display, inherit); font-size: 15px; font-weight: 600; color: var(--vy-ink); }
        .vys-headright { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .vys-seg { display: inline-flex; background: rgba(255,255,255,.6); border: 1px solid var(--vy-glass-border); border-radius: 999px; padding: 2px; }
        .vys-seg-i { padding: 5px 12px; border-radius: 999px; font-size: 12px; color: var(--vy-muted); text-decoration: none; }
        .vys-seg-i.is-on { background: #fff; color: var(--vy-ink); font-weight: 600; box-shadow: var(--vy-shadow-sm); }
        .vys-textbtn { border: none; background: transparent; font-family: inherit; font-size: 12px; font-weight: 600; color: var(--vy-accent-text); cursor: pointer; text-decoration: none; padding: 5px 6px; }

        /* ── Groups + rows ─────────────────────────────────────────────────────────────────────── */
        .vys-empty { text-align: center; padding: 32px 24px; color: var(--vy-muted); font-size: 13px; }
        .vys-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
        .vys-tab { border: 1px solid var(--vy-glass-border); background: rgba(255,255,255,0.7); border-radius: 999px; padding: 6px 13px; font-size: 12.5px; color: var(--vy-muted); cursor: pointer; font-family: inherit; }
        .vys-tab.is-on { background: var(--vy-grad); color: #fff; border-color: transparent; }
        .vys-tab-n { font-weight: 700; margin-left: 3px; opacity: 0.85; }
        .vys-cardhead { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
        .vys-cardtitle { font-size: 12.5px; font-weight: 600; color: var(--vy-ink); }
        .vys-group-title { font-size: 11px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--vy-muted); margin: 0 0 8px; }
        .vys-group-n { color: var(--vy-faint); margin-left: 4px; }
        .vys-row { display: flex; align-items: center; gap: 12px; padding: 11px 12px; border-radius: var(--vy-r-md, 12px); text-decoration: none; }
        .vys-row:hover { background: rgba(232,112,58,0.06); }
        .vys-row + .vys-row { border-top: 1px solid var(--vy-hairline); }
        .vys-tile { width: 34px; height: 34px; border-radius: 10px; background: rgba(232,112,58,.12); color: var(--vy-accent-text); display: grid; place-items: center; flex: none; }
        .vys-row-main { display: flex; flex-direction: column; gap: 2px; min-width: 0; flex: 1; }
        .vys-row-title { font-size: 13.5px; font-weight: 600; color: var(--vy-ink); }
        .vys-row-sub { color: var(--vy-muted); font-size: 12px; }
        .vys-row-meta { display: flex; gap: 7px; align-items: center; flex: none; }
        .vys-chev { color: var(--vy-faint); font-size: 15px; }
        .vys-av { width: 34px; height: 34px; border-radius: 50%; background: var(--vy-grad); color: #fff; font-size: 11.5px; font-weight: 600; display: grid; place-items: center; flex: none; }
        /* ⚠️ --vy-accent-text, not --vy-accent: the badge measured 4.41 on the card wash (10.5px → 4.5 bar). */
        .vys-badge { font-size: 10.5px; font-weight: 600; color: var(--vy-accent-text); background: rgba(232,112,58,0.10); border-radius: 6px; padding: 3px 8px; white-space: nowrap; }
        .vys-badge--soft { color: var(--vy-muted); background: rgba(120,70,40,0.06); }
        .vys-recent { display: flex; align-items: center; gap: 10px; padding: 9px 4px; text-decoration: none; border-top: 1px solid var(--vy-hairline); }
        .vys-recent:first-of-type { border-top: none; }
        .vys-recent-ico { width: 28px; height: 28px; border-radius: 8px; background: rgba(120,70,40,.06); color: var(--vy-muted); display: grid; place-items: center; flex: none; }
        .vys-recent-t { flex: 1; font-size: 13px; color: var(--vy-ink); }

        @media (max-width: 900px) {
            .vys-bar { flex-wrap: wrap; border-radius: var(--vy-r-md, 16px); padding: 10px 12px; }
            .vys-bar-input { flex: 1 1 60%; }
        }
    </style>
</div>
