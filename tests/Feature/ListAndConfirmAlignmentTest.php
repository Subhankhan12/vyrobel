<?php

declare(strict_types=1);

use App\Models\Reservation;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

// 2026-12-08 — two items of his list (briefs/LIST-2026-12-08.md), both seen in a local browser before and after:
//   · Roles & access: "the password input field and Save changes button are positioned lower than the corresponding label".
//     🔬 Before (1440): label top 2783, box and button top 2783 — the label beside the box, glued to it, its capitals at the
//     top of a 41px row; in "Assign a role" the same label sat in a third column with its box wrapped onto a new row.
//   · Reservations: "add adequate horizontal padding to the reservation table, including the reservation count and pagination
//     controls … increase the vertical padding of the table headers". 🔬 Before: 14–16px from the flush card's edge, a 39px
//     header row. After: 22px, and 16px + 14px around the headers (CSS in the operator layout, scoped to `.vy-res`).
// A layout is seen in a browser; what these pin is the STRUCTURE a later edit could quietly undo.

it('⚠️ puts each "Confirm with your password" label ABOVE its box — box and button side by side, the refusal under the row', function () {
    $s = seedScenario(1);
    $html = (string) $this->actingAs(operatorUser($s, [], 'Property Owner'))->get(route('app.roles'))->assertOk()->getContent();

    // the permission save: label and box inside one field, the button beside that field (not between label and box)
    expect($html)->toMatch('~<div class="vyr-confirm">\s*(?:\{\{--.*?--\}\}\s*)?<div class="vy-field vyr-confirm-pw">\s*<label class="vy-field-label" for="perm_pw">[^<]+</label>\s*<input id="perm_pw"~s')
        ->toMatch('~<input id="perm_pw"[^>]*>\s*</div>\s*<button type="submit" class="vy-btn vy-btn--accent vyr-confirm-btn">~s');

    // the assign form: the password is a field like the two selects before it, then the button
    expect($html)->toMatch('~<div class="vy-field" style="margin: 0;">\s*<label class="vy-field-label" for="assign_pw">[^<]+</label>\s*<input id="assign_pw"[^>]*>\s*</div>\s*<button type="submit" class="vy-btn vy-btn--accent vyr-confirm-btn">~s')
        ->toContain('.vyr-assign { display: grid; grid-template-columns: 1fr 1fr 1fr auto;');
});

it('⚠️ insets the Reservations table, its count and page controls, and its footer line 22px — the same on every tab', function () {
    $s = seedScenario(2);
    for ($i = 0; $i < 26; $i++) {   // a second page, so the count and page controls are drawn
        Reservation::create([
            'property_id' => $s['property']->id, 'lead_guest_id' => $s['guest']->id, 'status' => 'confirmed', 'source' => 'direct',
            'check_in' => '2026-09-02', 'check_out' => '2026-09-03', 'currency' => 'EUR', 'total_minor' => 0, 'reference' => 'R-ALIGN'.$i,
        ]);
    }
    $user = operatorUser($s, [], 'Front Desk');

    // (the fixture's stays are upcoming: the All and Upcoming tabs draw the table; the rules are the layout's, for every tab)
    foreach ([null, 'upcoming'] as $stage) {
        $html = (string) $this->actingAs($user)->get(route('app.reservations', array_filter(['stage' => $stage])))->assertOk()->getContent();
        expect($html)->toContain('<div class="vy-fl-note vy-res-note">')
            ->toContain('.vy-res .vy-utable thead th { padding-top: 16px; padding-bottom: 14px; }')
            ->toContain('.vy-res .vy-utable th:first-child, .vy-res .vy-utable td:first-child { padding-left: 22px; }')
            ->toContain('.vy-res .vy-utable th:last-child, .vy-res .vy-utable td:last-child { padding-right: 22px; }')
            ->not->toContain('style="padding: 0 16px 13px;"');
        if ($stage === null) {
            expect($html)->toContain('<div class="vy-res-pager">')->toContain('data-vy-pager');
        }
    }
});
