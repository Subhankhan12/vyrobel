{{-- ⚠️⚠️ ADMIN 05 (2026-09-26) — THE CONSOLE'S FIELD SYSTEM: one look for every input, dropdown, choice and switch in
     the platform console (the founder's ruling: every console form, not only the organisation screens).

     ⚠️ PROGRESSIVE, NEVER A REPLACEMENT. Every control stays the NATIVE element the form submits — the posted names are
     the behaviour contract the tests read. The shared select engine enhances two kinds of field:
       · <select data-searchable> — a searchable dropdown (type to filter, ↑/↓/Home/End, Enter, Esc), for the lists that
         grow without bound (organisation pickers) and the country list (data-flags adds each country's flag). The native
         select stays in the form, holds the value, and fires `change`; with no script it simply works as before.
       · <select multiple data-searchable> — the same dropdown as a CHECKLIST: each click ticks or unticks one row and the
         list stays open. A native multi-select drops every earlier choice on a plain click (only Ctrl/⌘-click adds),
         which is how a chosen audience quietly shrinks to one.
     Choice chips (.ad-choices) are plain radio buttons and the switch (.ad-switch) a plain checkbox — CSS only.
     ⚠️ No new dependency, no build step: the console has no Vite, no Alpine; the CSP allows this inline script. --}}
@once
<style>
    /* ── Fields ─────────────────────────────────────────────────────────────────────────────────────────────── */
    .ad-input {
        width: 100%; min-height: 46px; padding: 12px 14px; border-radius: 14px;
        border: 1px solid rgba(120, 86, 64, .16);
        background: linear-gradient(180deg, rgba(255, 255, 255, .95), rgba(255, 255, 255, .78));
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .9), 0 1px 2px rgba(80, 50, 30, .06);
        color: var(--ad-ink); font-family: var(--ad-sans); font-size: 14px; font-weight: 500; line-height: 1.35;
        transition: border-color .16s ease, box-shadow .16s ease, background-color .16s ease;
    }
    .ad-input::placeholder { color: var(--ad-faint); font-weight: 400; }
    .ad-input:hover { border-color: rgba(232, 112, 58, .38); background: #fff; }
    .ad-input:focus { outline: none; border-color: var(--ad-accent); background: #fff;
        box-shadow: 0 0 0 4px rgba(232, 112, 58, .16), 0 8px 22px -12px rgba(232, 112, 58, .55); }
    .ad-input[aria-invalid="true"], .ad-input:user-invalid {
        border-color: rgba(185, 56, 21, .6); background: #FFF9F6; box-shadow: 0 0 0 4px rgba(185, 56, 21, .10); }
    .ad-input:disabled { opacity: .55; cursor: not-allowed; }
    textarea.ad-input { min-height: 108px; resize: vertical; line-height: 1.55; }
    select.ad-input:not([multiple]) { cursor: pointer; }
    /* the shell's chevron is a background-IMAGE, which replaces the gradient above — so every plain dropdown was see-through
       beside the white text fields in the same form. The surface comes back as a colour, under the chevron. */
    select.ad-input { background-color: rgba(255, 255, 255, .86); }
    select.ad-input[multiple] { background-image: none; padding: 8px; min-height: 150px; }
    select.ad-input[multiple] option { padding: 8px 10px; border-radius: 9px; margin: 1px 0; }
    select.ad-input[multiple] option:checked { background: rgba(232, 112, 58, .16) linear-gradient(0deg, rgba(232, 112, 58, .16), rgba(232, 112, 58, .16)); color: var(--ad-ink); }
    .ad-label { font-weight: 700; letter-spacing: .08em; }
    :is(.ad-input, .ad-choices, .ad-combo, .ad-switch-row) + .ad-label { margin-top: 16px; }
    :is(.ad-reason-hint, .ad-field-error) + .ad-label { margin-top: 14px; }
    .ad-field { margin-bottom: 16px; }
    .ad-field-error { margin: 6px 0 0; font-size: 12px; font-weight: 600; color: #9A3412; }
    /* the name to type in a type-to-confirm label, exactly as stored: the label is uppercase and the check is exact, so an
       uppercased name invites a typed one that is then refused */
    .ad-label .ad-confirm-name { text-transform: none; letter-spacing: 0; font-size: 12.5px; font-weight: 700; color: var(--ad-ink);
        padding: 1px 7px; margin: 0 2px; border-radius: 6px; background: rgba(255, 255, 255, .8); border: 1px solid rgba(120, 86, 64, .16); }

    /* ── Checkboxes and the switch ──────────────────────────────────────────────────────────────────────────── */
    input[type=checkbox] {
        appearance: none; -webkit-appearance: none; flex: none; width: 20px; height: 20px; margin: 0;
        border-radius: 6px; border: 1.5px solid rgba(120, 86, 64, .38); background: rgba(255, 255, 255, .92);
        display: inline-grid; place-content: center; cursor: pointer;
        transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease;
    }
    input[type=checkbox]::before {
        content: ""; width: 11px; height: 11px; background: #fff; transform: scale(0); transition: transform .14s ease;
        clip-path: polygon(14% 44%, 0 65%, 50% 100%, 100% 16%, 80% 0%, 43% 62%);
    }
    input[type=checkbox]:hover { border-color: var(--ad-accent); }
    input[type=checkbox]:checked { background: var(--ad-accent); border-color: transparent; box-shadow: 0 4px 12px -4px rgba(232, 112, 58, .7); }
    input[type=checkbox]:checked::before { transform: scale(1); }
    input[type=checkbox].ad-switch { width: 42px; height: 24px; border-radius: 999px; border: 0; background: rgba(120, 86, 64, .22); place-content: center start; padding: 3px; }
    input[type=checkbox].ad-switch::before { width: 18px; height: 18px; border-radius: 50%; clip-path: none; transform: none; box-shadow: 0 1px 3px rgba(0, 0, 0, .25); transition: transform .18s ease; }
    input[type=checkbox].ad-switch:checked { background: var(--ad-accent); }
    input[type=checkbox].ad-switch:checked::before { transform: translateX(18px); }
    .ad-switch-row { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 14px;
        border: 1px solid rgba(120, 86, 64, .14); background: rgba(255, 255, 255, .6); cursor: pointer; }
    .ad-switch-row small { display: block; color: var(--ad-muted); font-size: 12px; font-weight: 400; margin-top: 2px; }

    /* ── Choice chips — radio buttons, for a handful of options ───────────────────────────────────────────── */
    .ad-choices { display: flex; flex-wrap: wrap; gap: 8px; border: 0; padding: 0; margin: 0; min-width: 0; }
    .ad-choices legend { padding: 0; }
    .ad-choice { position: relative; }
    .ad-choice input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .ad-choice span {
        display: inline-flex; align-items: center; gap: 7px; min-height: 40px; padding: 9px 16px; border-radius: 999px;
        border: 1px solid rgba(120, 86, 64, .18); background: rgba(255, 255, 255, .78); color: var(--ad-ink);
        font-size: 13px; font-weight: 600; cursor: pointer; user-select: none;
        transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease, color .15s ease;
    }
    .ad-choice span small { font-weight: 500; color: var(--ad-muted); }
    .ad-choice span:hover { border-color: rgba(232, 112, 58, .45); background: #fff; }
    .ad-choice input:checked + span { background: var(--ad-grad); color: #fff; border-color: transparent; box-shadow: 0 8px 18px -10px rgba(232, 112, 58, .9); }
    .ad-choice input:checked + span small { color: rgba(255, 255, 255, .85); }
    .ad-choice input:focus-visible + span { outline: 2px solid var(--ad-accent); outline-offset: 2px; }

    /* ── The searchable dropdown ───────────────────────────────────────────────────────────────────────────── */
    .ad-combo { position: relative; }
    .ad-combo-native { position: absolute !important; inset: auto !important; width: 1px !important; height: 1px !important; opacity: 0 !important; pointer-events: none !important; }
    /* the SAME chevron glyph every native select in the shell draws — recoloured on focus exactly as theirs is — which
       turns over while the list is open, so a searchable dropdown never looks like a different control beside a plain one */
    .ad-combo-trigger { display: flex; align-items: center; gap: 10px; text-align: left; cursor: pointer; padding-right: 38px; position: relative; }
    .ad-combo-trigger::after { content: ""; position: absolute; right: 13px; top: 50%; width: 14px; height: 14px; margin-top: -7px;
        background: no-repeat center / 14px 14px url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%235F5853' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E"); transition: transform .18s ease; }
    .ad-combo-trigger:focus::after, .ad-combo-trigger[aria-expanded="true"]::after { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%23932A07' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E"); }
    .ad-combo-trigger[aria-expanded="true"]::after { transform: rotate(180deg); }
    .ad-combo-flag:empty { display: none; }
    .ad-combo-value { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ad-combo-value.is-placeholder { color: var(--ad-faint); font-weight: 400; }
    .ad-combo-flag { font-size: 18px; line-height: 1; }
    .ad-combo-count { flex: none; font-size: 11.5px; font-weight: 700; color: #fff; background: var(--ad-accent); border-radius: 999px; padding: 2px 8px; }
    .ad-combo-count:empty { display: none; }
    /* ── The filter bar's own compact size, and the irreversible action ────────────────────────────────────── */
    /* in a filter bar the trigger takes the bar's own select look (the shell's `.ad-filters select`), and "Any …" is a real
       choice there, not a placeholder */
    .ad-filters .ad-combo { min-width: 220px; }
    .ad-filters .ad-combo-trigger { min-height: 0; padding: 9px 38px 9px 12px; border-radius: var(--ad-r-sm); border-color: var(--ad-border);
        background: rgba(255, 255, 255, .75); box-shadow: none; font-size: 13.5px; font-weight: 400; }
    .ad-filters .ad-combo-trigger:hover { background: rgba(255, 255, 255, .92); border-color: var(--ad-border-strong); }
    .ad-filters .ad-combo-trigger:focus { background: rgba(255, 255, 255, .92); border-color: var(--vy-accent-3); box-shadow: 0 0 0 3px var(--ad-accent-soft); }
    .ad-filters .ad-combo-value.is-placeholder { color: var(--ad-ink); }
    .ad-danger-zone { border: 1px solid rgba(180, 35, 24, .26); border-radius: 16px; padding: 18px;
        background: linear-gradient(180deg, rgba(255, 243, 239, .92), rgba(255, 250, 248, .72)); }
    .ad-btn--destroy { background: #B42318; color: #fff; border-color: transparent; box-shadow: 0 10px 22px -12px rgba(180, 35, 24, .8); }
    .ad-btn--destroy:hover { background: #912018; }
</style>
<script @nonce>
    // The shared select engine reads these words only on the two console layouts.
    window.VyAdminSelectText = {
        choose: @js(__('admin/partials/fields.choose')),
        search: @js(__('admin/partials/fields.search_placeholder')),
        searchNamed: @js(__('admin/partials/fields.search_named')),
        noneChosen: @js(__('admin/partials/fields.none_chosen')),
        trigger: @js(__('admin/partials/fields.trigger_label')),
        chosen: @js(collect(range(0, 199))->map(fn ($n) => trans_choice('admin/partials/fields.chosen_count', $n, ['count' => ':count', 'list' => ':list']))->all()),
        nothing: @js(__('admin/partials/fields.nothing_matches')),
        chooseOption: @js(__('admin/partials/fields.choose_an_option')),
    };
</script>
@endonce
