{{-- 2026-12-12 (D-VY28-UNSAFE-EVAL) — the page components that used to live INSIDE an x-data attribute as inline JavaScript objects
     (getters, methods, arrow functions — all refused by Alpine's CSP build). Each is registered here, once, on every page of the
     back office and the owner portal, so it exists even for a part of a page that arrives later in a Livewire update (Livewire does
     not run a <script> that comes in an update). Their PHP values arrive through the attribute: x-data="name(JS-literal of the values)" → `b`.
     ⚠️ Static JavaScript only: no Blade value is echoed into this file — every value a component needs comes in through `b`. The
     script body sits in a verbatim block, so nothing in it (a comment naming a directive, braces) is ever compiled as Blade.
     ⚠️ Never write the at-sign form of a directive in this header: Blade reads verbatim blocks BEFORE it strips comments. --}}
@once
<script @nonce>
@verbatim
    (function () {
        if (window.__vyMagics) return;
        window.__vyMagics = true;

        // ⚠️ 2026-12-12 (D-VY28-UNSAFE-EVAL) — the small helpers every page's Alpine attributes may call. Alpine's CSP build refuses
        //    globals (Math, Number, confirm, location …) and arrow functions inside an attribute; these give the same answers as
        //    `$name(…)` magics it allows. `$fill(text, { name: value })` puts values into a translated sentence (each :key replaced
        //    as plain text — never a `$&` pattern, which is why the old attributes passed `() => value` to replace()).
        document.addEventListener('alpine:init', function () {
            var A = window.Alpine;
            A.magic('fill', function () {
                return function (text, values) {
                    var out = String(text == null ? '' : text);
                    Object.keys(values || {}).sort(function (a, b) { return b.length - a.length; }).forEach(function (k) {
                        out = out.split(':' + k).join(values[k] == null ? '' : String(values[k]));
                    });
                    return out;
                };
            });
            A.magic('round', function () { return function (n) { return Math.round(Number(n) || 0); }; });
            A.magic('floor', function () { return function (n) { return Math.floor(Number(n) || 0); }; });
            A.magic('ceil', function () { return function (n) { return Math.ceil(Number(n) || 0); }; });
            A.magic('abs', function () { return function (n) { return Math.abs(Number(n) || 0); }; });
            A.magic('min', function () { return function () { return Math.min.apply(null, Array.prototype.slice.call(arguments)); }; });
            A.magic('max', function () { return function () { return Math.max.apply(null, Array.prototype.slice.call(arguments)); }; });
            A.magic('num', function () { return function (v) { return Number(v); }; });
            A.magic('str', function () { return function (v) { return String(v == null ? '' : v); }; });
            A.magic('enc', function () { return function (v) { return encodeURIComponent(String(v == null ? '' : v)); }; });
            A.magic('confirm', function () { return function (text) { return window.confirm(String(text)); }; });
            A.magic('go', function () { return function (url) { window.location.href = String(url); }; });
            A.magic('back', function () { return function () { window.history.back(); }; });
            // $all(a = 1, b = 2, act()) — several steps in one attribute, in order (the CSP build allows one expression; a call's
            // arguments are evaluated left to right, so each step runs, then the last one's value is returned)
            A.magic('all', function () { return function () { return arguments.length ? arguments[arguments.length - 1] : undefined; }; });
            // the few things an attribute used to do to an element itself (the CSP build refuses a property write on a DOM object)
            A.magic('focusLater', function (el) { return function (target) { var t = target || el; window.Alpine.nextTick(function () { if (t && t.focus) t.focus(); }); }; });
            A.magic('setValue', function () { return function (input, value) { if (input) { input.value = value == null ? '' : String(value); input.dispatchEvent(new Event('input', { bubbles: true })); } }; });
            // $setFrame('id', url) — the CSP build refuses an expression on or reaching an <iframe>; this sets one's address by its id
            A.magic('setFrame', function () { return function (id, url) { var f = document.getElementById(String(id)); if (f && f.tagName === 'IFRAME' && f.getAttribute('src') !== String(url)) f.setAttribute('src', String(url)); }; });
            A.magic('merge', function () { return function () { return Object.assign.apply(null, [{}].concat(Array.prototype.slice.call(arguments))); }; });
            // $anyIncludes(list, text) — does any entry contain the text (lower-cased search over lower-cased entries)
            A.magic('anyIncludes', function () { return function (list, text) { var q = String(text == null ? '' : text).toLowerCase(); return (list || []).some(function (h) { return String(h).includes(q); }); }; });
            A.magic('appendValue', function () { return function (input, text) { if (!input) return; input.value += String(text == null ? '' : text); input.dispatchEvent(new Event('input', { bubbles: true })); input.focus(); }; });
            A.magic('indeterminate', function () { return function (input, on) { if (input) input.indeterminate = !!on; }; });
            A.magic('withQuery', function () { return function (a) { if (a && a.dataset) a.href = (a.dataset.exportBase || a.href) + window.location.search; }; });
            A.magic('queryString', function () { return function () { return window.location.search.slice(1); }; });
            // $hideLater($data, 'show', 7000) — a flag turned off after a while (an attribute cannot hold the arrow setTimeout needs)
            A.magic('hideLater', function () { return function (data, key, ms) { setTimeout(function () { data[key] = false; }, Number(ms) || 0); }; });
            // $copyFlash(text, $data, 'copied', 1600) — copy to the clipboard, then raise the flag for a moment (only once it really copied)
            A.magic('copyFlash', function () {
                return function (text, data, key, ms) {
                    if (!navigator.clipboard) return;
                    navigator.clipboard.writeText(String(text)).then(function () {
                        data[key] = true;
                        setTimeout(function () { data[key] = false; }, Number(ms) || 1600);
                    }).catch(function () {});
                };
            });
            // the money read-out under an amount field (what is recorded, and how to write it) — window.vyLocalNumber, reached without a global
            A.magic('readout', function () {
                return function () { return window.vyLocalNumber ? window.vyLocalNumber.readout.apply(window.vyLocalNumber, arguments) : ''; };
            });
        });
    })();
@endverbatim
</script>
<script @nonce>
@verbatim
    (function (register) {
        if (window.Alpine && window.Alpine.data) { register(); }
        document.addEventListener('alpine:init', register);
    })(function () {
        var Alpine = window.Alpine;
            // from livewire/owner/help.blade.php:40
            Alpine.data('vyOwnerHelp', (b) => ({ q: '', faqs: b.v1, get anyMatch() { return this.faqs.some(t => t.includes(this.q.toLowerCase())); } }));
            // from livewire/owner/reviews.blade.php:46
            Alpine.data('vyOwnerReviews', (b) => ({ filter: 'all', rows: b.v1, get shown() { return this.filter === 'all' ? this.rows.length : this.rows.filter(k => k === this.filter).length; } }));
            // from livewire/owner/units.blade.php:387
            Alpine.data('vyOwnerUnitDays', (b) => ({ sel: null, selLabel: '', selCount: 0, dayDetails: b.v1, get selStays() { return this.sel !== null ? (this.dayDetails[this.sel] || []) : []; } }));
            // from livewire/front-desk.blade.php:119
            Alpine.data('vyFdTimeline', (b) => ({
                            nowMin: b.v1,
                            start: b.v2, span: b.v3,
                            get nowPos() { return this.nowMin === null ? 0 : Math.max(0, Math.min(100, ((this.nowMin - this.start) / this.span) * 100)); },
                            get nowLabel() { return this.nowMin === null ? '' : String(Math.floor(this.nowMin / 60)).padStart(2, '0') + ':' + String(this.nowMin % 60).padStart(2, '0'); },
                            init() { if (this.nowMin !== null) { setInterval(() => { this.nowMin = (this.nowMin + 1) % 1440; }, 60000); } }
                        }));
            // from livewire/owner/rates.blade.php:247 (by hand: its values sat inside quoted strings)
            Alpine.data('vyOwnerRates', (b) => ({ map: b.map, rate: b.rate, weekend: Number(b.weekend), min: b.min,
                prefill(id) { const m = this.map[id]; if (m) { this.rate = m.rate; this.weekend = m.weekend; this.min = m.min; } } }));
            // from livewire/front-desk.blade.php:69
            Alpine.data('vyFrontDesk', (b) => ({
                    tab: 'arrivals',
                    modal: null, row: {}, keycards: 2, collectAmt: '', payKey: '', checks: { id: false, reg: false }, moveTarget: '',
                    walkinUnits: b.v1, walkinToday: b.v2,
                    wi: { first: '', last: '', nights: 1, unit: '', roomType: '', collect: false, amt: '', method: 'cash' },
                    newKey() { return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('k' + Date.now() + Math.floor(Math.random() * 1e6)); },
                    defaultAmt(r) { return r.balance_minor ? (r.balance_minor / 100).toFixed(2) : ''; },
                    openCheckin(r) { this.row = r; this.keycards = 2; this.checks = { id: false, reg: false }; this.collectAmt = this.defaultAmt(r); this.payKey = this.newKey(); this.modal = 'checkin'; },
                    openCheckout(r) { this.row = r; this.collectAmt = this.defaultAmt(r); this.payKey = this.newKey(); this.modal = 'checkout'; },
                    openCollect(r) { this.row = r; this.collectAmt = this.defaultAmt(r); this.payKey = this.newKey(); this.modal = 'collect'; },
                    openMove(r) { this.row = r; this.moveTarget = ''; this.modal = 'move'; },
                    openWalkIn() { this.wi = { first: '', last: '', nights: 1, unit: '', roomType: '', collect: false, amt: '', method: 'cash' }; this.modal = 'walkin'; },
                    walkCheckout() { const d = new Date(this.walkinToday + 'T00:00:00'); d.setDate(d.getDate() + Math.max(1, parseInt(this.wi.nights) || 1)); const y = d.getFullYear(), m = String(d.getMonth() + 1).padStart(2, '0'), day = String(d.getDate()).padStart(2, '0'); return y + '-' + m + '-' + day; },
                    close() { this.modal = null; }
                }));
            // from livewire/operator/operator-inbox.blade.php:6
            Alpine.data('vyInboxPage', (b) => ({
        assignOpen: false, linkOpen: false,
        composeOpen: false, composeGuest: null, composeTemplate: '', composeBody: '', composeFind: '',
        composeKind: b.v1, composeOwner: null, composeOwnerFind: '',
        composeOwnerNames: b.v2,
        composeOwnerName() { return this.composeOwner ? (this.composeOwnerNames[this.composeOwner] || b.v3) : ''; },
        setComposeKind(kind) { this.composeKind = kind; },
        composeData: b.v4,
        composeAccount: b.v5,
        composeNames: b.v6,
        composeName() { return this.composeGuest ? (this.composeNames[this.composeGuest] || b.v7) : ''; },
        pickComposeGuest(id) { this.composeGuest = id; this.refillCompose(); },
        pickComposeTemplate(key) { this.composeTemplate = (this.composeTemplate === key ? '' : key); this.refillCompose(); },
        refillCompose() {
            // Pre-fill the editable body from the chosen template merged for the chosen guest; the operator then
            // reviews/edits and THAT text is what sends. Never overwrites text the operator has already typed for
            // a different template without an explicit template pick.
            if (this.composeGuest && this.composeTemplate && this.composeData[this.composeGuest]) {
                this.composeBody = this.composeData[this.composeGuest][this.composeTemplate] || '';
            }
        }
    }));
            // from livewire/owner/add-unit.blade.php:113
            Alpine.data('vyOwnerAddUnit', (b) => ({
            step: 1,
            name: b.v1, kind: b.v2,
            town: b.v3, address: b.v4,
            beds: b.v5, baths: b.v6,
            sleeps: b.v7, minNights: b.v8,
            amenities: b.v9, nightly: b.v10,
            cleaning: b.v11, coverUrl: '', photo2Url: '', notes: b.v12,
            pct: b.v13, sym: b.v14, lim: b.v15,
            kindLabels: b.v16, amNames: b.v17,
            get canNext1() { return this.name.trim().length > 0 },
            get stepLabel() { return b.v18.replace(':step', this.step) },
            get kindLabel() { return this.kindLabels[this.kind] || '' },
            get previewName() { return this.name.trim() || b.v19 },
            get previewSub() { return this.kindLabel + (this.town.trim() ? ' · ' + this.town.trim() : '') },
            get previewRate() { return this.nightly.trim() ? this.sym + this.nightly.trim() : this.sym + '—' },
            get hasAmenities() { return this.amenities.length > 0 },
            get previewAmenities() { return this.amenities.slice(0, 4).map(id => this.amNames[id]).filter(Boolean) },
            get netNight() {
                if (this.pct === null) return null;
                const n = parseFloat(String(this.nightly).replace(/[^0-9.]/g, ''));
                if (!n || n <= 0) return null;
                return this.sym + Math.round(n * (1 - this.pct / 100));
            },
            isAm(id) { return this.amenities.includes(id) },
            toggleAm(id) { const i = this.amenities.indexOf(id); i >= 0 ? this.amenities.splice(i, 1) : this.amenities.push(id) },
            inc(k, max) { if (this[k] < max) this[k]++ },
            dec(k, min) { if (this[k] > min) this[k]-- },
            onCover(e) { const f = e.target.files[0]; this.coverUrl = f ? URL.createObjectURL(f) : '' },
            onPhoto2(e) { const f = e.target.files[0]; this.photo2Url = f ? URL.createObjectURL(f) : '' },
            go(s) { this.step = s; window.scrollTo({ top: 0, behavior: 'smooth' }) }
        }));
            // from livewire/owner/block-calendar.blade.php:127
            Alpine.data('vyOwnerBlockCal', (b) => ({
                selecting:false, selStart:null, selEnd:null,
                reason:b.v1, note:'', repeat:false, freq:'weekly', count:4, max:b.v6,
                nightsText:b.v2, summaries:b.v3,
                get lo(){ return this.selStart===null?null:(this.selStart<=this.selEnd?this.selStart:this.selEnd); },
                get hi(){ return this.selStart===null?null:(this.selStart>=this.selEnd?this.selStart:this.selEnd); },
                get hasSel(){ return this.selStart!==null; },
                get nights(){ if(this.selStart===null) return 0; return Math.round((new Date(this.hi)-new Date(this.lo))/86400000)+1; },
                inSel(d){ return this.hasSel && d>=this.lo && d<=this.hi; },
                startSel(d){ this.selecting=true; this.selStart=d; this.selEnd=d; },
                overSel(d){ if(this.selecting) this.selEnd=d; },
                endSel(){ this.selecting=false; },
                // KEYBOARD path. The drag above is mousedown+mouseenter, which a keyboard can never produce,
                // so Enter/Space on a day lands here instead: the first press anchors, the second extends to
                // a range, a third starts over. Bound so it fires only when the click carries no pointer detail, which is true ONLY for a
                // keyboard-activated click — so mouse behaviour is left exactly as designed.
                pickSel(d){ if(this.selStart===null || this.selEnd!==this.selStart){ this.selStart=d; this.selEnd=d; } else { this.selEnd=d; } },
                reset(){ this.selecting=false; this.selStart=null; this.selEnd=null; this.repeat=false; },
                fmt(d,y){ return new Date(d+'T00:00:00').toLocaleDateString(b.v4, y?{day:'numeric',month:'short',year:'numeric'}:{day:'numeric',month:'short'}); },
                get selRangeText(){ if(!this.hasSel) return ''; return this.lo===this.hi ? this.fmt(this.hi,true) : b.v5.replace(':start', this.fmt(this.lo,false)).replace(':end', this.fmt(this.hi,true)); },
                get repeatSummary(){ return (this.summaries[this.freq] || {})[this.count] || ''; },
                dec(){ if(this.count>2) this.count--; },
                inc(){ if(this.count<this.max) this.count++; },
                doBlock(){ this.$refs.blockForm.submit(); }
            }));
            // from livewire/housekeeping-board.blade.php:8 (by hand: its route URLs sat inside quoted strings)
            Alpine.data('vyHousekeeping', (b) => ({
        view: localStorage.getItem('vy:hk:view') || 'list',
        detail: b.detail, assign: null, assignAllOpen: false, report: null,
        setView(v) { this.view = v; localStorage.setItem('vy:hk:view', v); },
        assignUrl(id) { return b.assignUrl.replace('__ID__', id); },
        statusUrl(id) { return b.statusUrl.replace('__ID__', id); },
        photoUrl(id) { return b.photoUrl.replace('__ID__', id); },
        reportUrl(id) { return b.reportUrl.replace('__ID__', id); },
        /* ⚠️ THE UNDO FOR THE LINE ABOVE. 🔬 Measured 2026-09-22: three photo families exist in this
             app (housekeeping · maintenance · room-types) and TWO of the three already offer a delete
             control on the thumbnail. Housekeeping was the exception: a clean could be photographed
             and the photo shown, and no operator could ever remove one — a wrong or accidental shot
             was permanent. The route existed, fully written and gated, and had no way in. */
        photoDeleteUrl(taskId, mediaId) { return b.photoDeleteUrl.replace('__TASK__', taskId).replace('__MEDIA__', mediaId); },
        /* GATE 8.1 — drag-lane-move. FORWARD-ONLY through the real status enum (a backward drop is a no-op:
             the enum is a forward workflow, and updateStatus only accepts in_progress/clean/inspected). The
             drop POSTs the SAME certified, gated status route the buttons use — no new backend, no date math. */
        csrf: b.csrf, hkOrder: ['pending', 'in_progress', 'clean', 'inspected'],
        dragging: false, dragTask: '', dragIdx: -1,
        hkStart(e, id, status) { this.dragTask = id; this.dragIdx = this.hkOrder.indexOf(status); this.dragging = true; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', id); },
        hkEnd() { this.dragging = false; this.dragTask = ''; this.dragIdx = -1; },
        // Only the IMMEDIATE next lane is a valid target — the drag is a 1:1 stand-in for the forward button
        // (never a multi-step skip that would leave started_at unset). Requires an ACTIVE in-page card drag.
        hkForward(laneKey) { return this.dragging && this.hkOrder.indexOf(laneKey) === this.dragIdx + 1; },
        hkDrop(laneKey) {
            const task = this.dragTask;   // capture BEFORE hkEnd() clears it
            const ok = this.dragging && task && this.hkOrder.indexOf(laneKey) === this.dragIdx + 1;
            this.hkEnd();
            if (! ok) return;   // aborted/stale drag, non-adjacent, or an external source → no-op
            const f = document.createElement('form');
            f.method = 'POST'; f.action = this.statusUrl(task);
            const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
            add('_token', this.csrf); add('status', laneKey);
            document.body.appendChild(f); f.submit();
        },
        /* GATE 8.3 — collapsible lanes. Per-lane collapse state, persisted; the "done" lanes (clean/
             inspected) default collapsed so the eye lands on what still needs work. A collapsed lane keeps its
             header (and stays a drop target for the drag). */
        collapsed: (() => { try { return JSON.parse(localStorage.getItem('vy:hk:collapsed')) || { clean: true, inspected: true }; } catch (e) { return { clean: true, inspected: true }; } })(),
        toggleLane(k) { this.collapsed = { ...this.collapsed, [k]: ! this.collapsed[k] }; localStorage.setItem('vy:hk:collapsed', JSON.stringify(this.collapsed)); },
        laneOpen(k) { return ! this.collapsed[k]; },
     }));
            // from livewire/operator/partials/rack-new-reservation.blade.php:38
            Alpine.data('vyRackNew', (b) => ({
        open: true, dirty: false, booking: false, nameMissing: false, applying: false,
        key: 'vyrobel:rack-new-reservation:guest',
        who: b.v1,
        gf: '', gl: '',
        adults: b.v2,
        source: b.v3,
        sel: b.v4, selTotal: b.v5, selLabel: b.v6,
        selSymbol: b.v7, selNightly: b.v8, selUnpriced: b.v9,
        rate: b.v10, ratePrefill: b.v11, rateErr: '', nights: b.v12,
        confirmSeason: null, seasons: {}, priceErr: {}, priceBusy: -1,
        init() {
            // ⚠️ The name comes back ONLY across this dialog's own Check rack (the kept marker it sends — never the name);
            //    any other way in starts empty and forgets it, so a guest's name never fills the NEXT booking (the review).
            //    And only for the person who typed it: sign-out does not clear this tab, so the next person to sign in here
            //    could otherwise reach it through the history (the review).
            if (new URLSearchParams(location.search).get('kept') === '1') {
                try { const g = JSON.parse(sessionStorage.getItem(this.key) || 'null'); if (g && g.who === this.who) { this.gf = String(g.gf || ''); this.gl = String(g.gl || '');
                    // the booking-only nightly rate typed since (a refresh brings it back like the name) — a typed one only, else the rack rate
                    if (b.v13 && typeof g.rate === 'string') { this.rate = g.rate !== '' ? g.rate.slice(0, 20) : this.ratePrefill; } } else { this.forget(); } } catch (e) {}
            } else { this.forget(); }
            this.$watch('gf', () => { this.keep(); this.nameMissing = false; }); this.$watch('gl', () => { this.keep(); this.nameMissing = false; });
            this.$watch('rate', () => this.keep());
            // a browser that restores the date boxes on reload must not leave Confirm booking the dates checked before
            const ci = document.getElementById('vy-rnr-ci'); const co = document.getElementById('vy-rnr-co');
            if (ci && co && (ci.value !== b.v14 || co.value !== b.v15)) this.dirty = true;
            // the facts each Apply view shows — data, never parsed back out of the page
            try { this.seasons = JSON.parse((document.getElementById('vy-rnr-seasons') || {}).textContent || '{}') || {}; } catch (e) {}
            // back to a page that had already sent its booking, a price or a season: start again rather than a stuck busy state
            window.addEventListener('pageshow', (e) => { if (e.persisted && (this.booking || this.applying || this.priceBusy !== -1)) location.reload(); });
        },
        keep() { try { sessionStorage.setItem(this.key, JSON.stringify({ who: this.who, gf: this.gf, gl: this.gl, rate: this.edited() ? this.rate : '' })); } catch (e) {} },
        forget() { try { sessionStorage.removeItem(this.key); } catch (e) {} },
        pick(el) {
            this.sel = el.dataset.unit; this.selTotal = el.dataset.total; this.selLabel = el.dataset.label;
            this.selSymbol = el.dataset.symbol || ''; this.selNightly = el.dataset.nightly || ''; this.selUnpriced = el.dataset.unpriced === '1';
            // the rate box follows the picked unit's rack rate until somebody types their own
            const p = el.dataset.rate || ''; if (! this.edited()) { this.rate = p; } this.ratePrefill = p; this.rateErr = '';
        },
        // ⚠️ A RATE FOR THIS BOOKING ONLY — sent only when it differs from the rack rate (the write checks it again, and writes no rate)
        // (an amount that equals the rack rate however it is written — 100, 100.00 — is the rack rate, not a rate of its own)
        edited() {
            if (this.rate.trim() === '') return false;
            return this.ratePrefill === '' || this.rateMinor() !== window.vyLocalNumber.toMinor(this.ratePrefill, b.v16);
        },
        rateMinor() { return window.vyLocalNumber.toMinor(this.rate, b.v17); },
        money(m) { return this.selSymbol + (m / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        totalText() { if (! this.edited()) return this.selTotal; const m = this.rateMinor(); return m === null ? '—' : this.money(m * this.nights); },
        confirmBooking() {   // was confirm(): renamed so it is never read as the browser's confirm()
            if (! this.sel || this.dirty || this.booking) return;
            // the write refuses a guest with no name — say so here, beside the boxes, rather than on another page
            if (this.gf.trim() === '' && this.gl.trim() === '') { this.nameMissing = true; document.getElementById('vy-rnr-gf').focus(); return; }
            // a room whose type has no rate for these nights (2026-12-08) is booked only at a price typed for this booking — asked for here
            if (this.selUnpriced && ! this.edited()) { this.rateErr = b.v18; const f = document.getElementById('vy-rnr-nightly'); if (f) f.focus(); return; }
            // a typed rate that is not a price is said beside its box, not refused on another page
            if (this.edited() && this.rateMinor() === null) { this.rateErr = b.v19; const f = document.getElementById('vy-rnr-nightly'); if (f) f.focus(); return; }
            this.booking = true;
            // ⚠️ 2026-12-08 — the name STAYS in the tab across the POST: a refusal comes back into this dialog (kept=1) and brings it
            //    back; a booking made clears it on the Calendar it lands on, and any other way in forgets it (init)
            this.keep();
            document.getElementById('vy-rnr-f-' + this.sel).requestSubmit();
        },
        // ⚠️ From the Apply view, Escape, the cross and a click outside step back to the booking, as the New reservation page's does —
        //    they closed the whole dialog and forgot the guest's name (the review, L4)
        close() { if (this.confirmSeason) { this.closeSeason(); return; } this.open = false; this.forget(); history.replaceState({}, '', location.pathname + b.v20); },
        // ⚠️ Opens the Apply view — the Rates page's own disclosure; only its own button applies. The name typed so far is kept
        //    in the tab, to come back with the dialog.
        openSeason(id) {
            this.keep(); this.confirmSeason = this.seasons[id] || null;
            this.$nextTick(() => requestAnimationFrame(() => requestAnimationFrame(() => { const b = document.getElementById('vy-rnr-back-' + id); if (b) b.focus(); })));
        },
        closeSeason() {
            const id = this.confirmSeason ? this.confirmSeason.id : ''; this.confirmSeason = null;
            this.$nextTick(() => requestAnimationFrame(() => requestAnimationFrame(() => { const b = document.getElementById('vy-rnr-apply-' + id); if (b) b.focus(); })));
        },
        // the server's own money reader (LocalNumber/MoneyInput, D-MONEY-COMMA): 150,50 and 150.50 are both cents
        priceSubmit(e, i) {
            const field = document.getElementById('vy-rnr-rate-' + i); const raw = field ? field.value : '';
            if (window.vyRnrPriceMinor(raw) === null) { e.preventDefault(); this.priceErr[i] = b.v21; return; }
            this.keep(); this.priceBusy = i;
        },
    }));
            // from livewire/owner/unit-detail.blade.php:192
            Alpine.data('vyOwnerUnitPricing', (b) => ({ editing: false, rate: b.v1, weekend: b.v2, num(v) { const n = window.vyLocalNumber ? window.vyLocalNumber.normalize(String(v), 2) : String(v); return n === null || isNaN(Number(n)) ? 0 : Number(n); } }));
            // from livewire/reservation-rack.blade.php:131
            Alpine.data('vyReservationRack', (b) => ({
                     dragging: false, dragRes: '', dragLine: '',
                     base: b.v1, csrf: b.v2,
                     start: b.v3, days: b.v4, rt: b.v5,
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
                 }));
            // from livewire/owner/dashboard.blade.php:331 (by hand: its rows were built by a Blade loop inside the attribute)
            Alpine.data('vyOwnerUpcoming', (b) => ({
                src: 'all', status: 'all', sortDesc: false, fOpen: false,
                rows: b.rows,
                match(r) { return (this.src === 'all' || this.src === r.s) && (this.status === 'all' || this.status === r.st); },
                get anyVisible() { return this.rows.some((r) => this.match(r)); },
                get activeCount() { return (this.src !== 'all' ? 1 : 0) + (this.status !== 'all' ? 1 : 0); },
            }));
            // ── lifted components end ──
    });
@endverbatim
</script>
@endonce
