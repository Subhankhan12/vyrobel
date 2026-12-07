{{-- The select engine's own words for its SEARCHABLE fields (components/vy-selects, enhanceField: a select carrying
     data-searchable, single or a multiple CHECKLIST). The engine enhances such a field only on a page that carries these
     words, so a page opts in by including this once: the console's field partial (both console layouts) and, since
     2026-12-07, the team schedule's Add shift dialog (team members and days as checklists).
     ⚠️ ONE definition, moved here unchanged from the console partial; the keys stay where they were translated
     (admin/partials/fields), so every finished language keeps its words. --}}
@once
<script @nonce>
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
