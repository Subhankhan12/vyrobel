<?php

declare(strict_types=1);

use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

it('offers only manually received channels on the Privacy desk form', function () {
    $html = (string) $this->actingAs(platformAdmin(), 'admin')->get(route('admin.privacy.index'))->assertOk()->getContent();

    expect(preg_match('~<select\b[^>]*\bid="pr-channel"[^>]*>(.*?)</select>~s', $html, $select))->toBe(1);
    preg_match_all('~<option\b[^>]*\bvalue="([^"]+)"~', $select[1], $options);

    expect($options[1])->toEqualCanonicalizing(['email', 'letter', 'phone', 'hotel']);
})->group('security');

it('rejects a forged in-app channel on manual intake without recording a request', function () {
    $user = User::factory()->create();

    $this->actingAs(platformAdmin(), 'admin')->post(route('admin.privacy.store'), [
        'kind' => 'delete', 'subject_kind' => 'account_holder', 'email' => $user->email,
        'channel' => 'in_app', 'received_on' => today()->toDateString(), 'reason' => 'Account deletion requested.',
    ])->assertSessionHasErrors('channel');

    expect(PrivacyRequest::query()->where('subject_user_id', $user->id)->exists())->toBeFalse();
})->group('security');

it('records each manually received channel on the Privacy desk', function (string $channel) {
    $user = User::factory()->create();

    $this->actingAs(platformAdmin(), 'admin')->post(route('admin.privacy.store'), [
        'kind' => 'export', 'subject_kind' => 'account_holder', 'email' => $user->email,
        'channel' => $channel, 'received_on' => today()->toDateString(), 'reason' => 'Account data export requested.',
    ])->assertSessionHasNoErrors();

    expect(PrivacyRequest::query()->where('subject_user_id', $user->id)->sole()->channel)->toBe($channel);
})->with(['email', 'letter', 'phone', 'hotel'])->group('security');
