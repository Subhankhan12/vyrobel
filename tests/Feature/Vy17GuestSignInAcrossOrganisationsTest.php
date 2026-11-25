<?php

declare(strict_types=1);

use App\Auth\GuestUserProvider;
use App\Models\Guest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ⚠️⚠️ D-VY17-SIGNIN (found 2026-11-24 with VY-17; fixed 2026-11-25) — ONE EMAIL, A PORTAL ACCOUNT AT TWO ORGANISATIONS.
//
// Guest records are per organisation, so a guest of two hotels on this platform holds two accounts under one email. Sign-in looked the
// email up with `->first()` — in no defined order — and checked the password against THAT record only: the guest could never sign into
// the other account, whatever they typed. Now the account whose password matches is the one signed in; with no password (a reset
// link) the most recently active one; and a single account behaves exactly as before.

uses(DatabaseTransactions::class);

function vy17Claim(Guest $guest, string $email, string $password, string $updatedAt): Guest
{
    $guest->update(['email' => $email]);
    $guest->password = $password;   // hashed by the cast
    $guest->email_verified_at = now();
    $guest->save();
    DB::table('guests')->where('id', $guest->id)->update(['updated_at' => $updatedAt]);

    return $guest->fresh();
}

it('⚠️⚠️ signs a guest into the account whose password matches — at either of the two organisations', function () {
    $email = 'two-hotels-'.Str::lower(Str::random(8)).'@example.test';
    $first = seedScenario(1);
    $older = vy17Claim($first['guest'], $email, 'password at the first hotel', '2026-01-01 10:00:00');
    $second = seedScenario(1);
    $newer = vy17Claim($second['guest'], $email, 'password at the second hotel', '2026-06-01 10:00:00');
    expect($older->organization_id)->not->toBe($newer->organization_id);

    // the OLDER account — the one a plain "first" never reached once the newer one sorted ahead of it
    $this->post('/guest/login', ['email' => $email, 'password' => 'password at the first hotel'])->assertRedirect(route('guest.trips'));
    $this->assertAuthenticatedAs($older, 'guest');
    Auth::guard('guest')->logout();

    $this->post('/guest/login', ['email' => $email, 'password' => 'password at the second hotel'])->assertRedirect(route('guest.trips'));
    $this->assertAuthenticatedAs($newer, 'guest');
    Auth::guard('guest')->logout();

    // a password that is neither one signs nobody in
    $this->post('/guest/login', ['email' => $email, 'password' => 'neither'])->assertSessionHasErrors('email');
    $this->assertGuest('guest');
});

it('with no password given (a reset), it answers the MOST RECENTLY ACTIVE account — the same one every time', function () {
    $email = 'reset-two-'.Str::lower(Str::random(8)).'@example.test';
    $first = seedScenario(1);
    vy17Claim($first['guest'], $email, 'one', '2026-01-01 10:00:00');
    $second = seedScenario(1);
    $newer = vy17Claim($second['guest'], $email, 'two', '2026-06-01 10:00:00');

    $provider = Auth::createUserProvider('guests');
    expect($provider)->toBeInstanceOf(GuestUserProvider::class);
    expect($provider->retrieveByCredentials(['email' => $email])?->getAuthIdentifier())->toBe($newer->id);
    expect($provider->retrieveByCredentials(['email' => $email])?->getAuthIdentifier())->toBe($newer->id);
});

it('one account behaves exactly as before: the right password signs in, a wrong one does not', function () {
    $email = 'one-hotel-'.Str::lower(Str::random(8)).'@example.test';
    $s = seedScenario(1);
    $guest = vy17Claim($s['guest'], $email, 'the only password', '2026-03-01 10:00:00');

    $this->post('/guest/login', ['email' => $email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('/guest/login', ['email' => $email, 'password' => 'the only password'])->assertRedirect(route('guest.trips'));
    $this->assertAuthenticatedAs($guest, 'guest');
});
