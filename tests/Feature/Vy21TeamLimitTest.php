<?php

declare(strict_types=1);

use App\Exceptions\Authorization\RoleAssignmentException;
use App\Exceptions\Billing\TeamLimitReached;
use App\Models\Membership;
use App\Models\OwnerInvite;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BillingService;
use App\Services\OwnerInviteService;
use App\Services\RoleAssignmentService;
use App\Support\Billing\TeamSeats;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * VY-21 — HIS RULING OF 2026-12-10: "Enforce the limit of 5". On Essential a sixth staff member is refused with a message
 * offering Pro; existing members are never removed; Pro and the free trial stay unlimited; property owners do not count.
 * (docs/memory/briefs/PRICE-AND-TEAM-LIMIT-2026-12-10.md)
 *
 * A seat = a person with a back-office role, or an open staff invite ({@see TeamSeats}).
 */
uses(DatabaseTransactions::class);

/** An organisation on a PAID plan of the given tier (status active), with one admin — who is staff seat #1. */
function vy21Org(string $planCode = 'essential_monthly', string $status = 'active'): array
{
    Mail::fake();
    $s = seedScenario(1);
    app(BillingService::class)->ensurePlans();
    Subscription::create([
        'organization_id' => $s['org']->id, 'plan_id' => Plan::query()->where('code', $planCode)->value('id'),
        'status' => $status, 'trial_ends_at' => $status === 'trialing' ? now()->addDays(10) : null,
        'current_period_end' => now()->addMonth(),
    ]);
    $admin = operatorUser($s, ['email' => 'vy21-admin-'.Str::lower(Str::random(6)).'@probe.test'], 'Property Owner');

    return ['s' => $s, 'admin' => $admin];
}

function vy21Invite(string $role = 'manager', ?string $email = null): array
{
    return app(OwnerInviteService::class)->invite('Staff '.Str::random(4), $email ?? 'vy21-'.Str::lower(Str::random(8)).'@probe.test', [], null, $role);
}

it('⚠️⚠️ VY-21 — Essential: the admin + 4 staff invites fill the 5 places, and the next staff invite is refused with nothing written', function () {
    vy21Org();
    expect(TeamSeats::limit())->toBe(5)->and(TeamSeats::used())->toBe(1);   // the admin

    for ($i = 0; $i < 4; $i++) {
        vy21Invite($i % 2 === 0 ? 'manager' : 'accountant');
    }
    expect(TeamSeats::used())->toBe(5);

    $invites = OwnerInvite::query()->count();
    $users = User::query()->count();
    $email = 'vy21-sixth-'.Str::lower(Str::random(6)).'@probe.test';

    expect(fn () => vy21Invite('manager', $email))
        ->toThrow(TeamLimitReached::class, 'Move to Pro for an unlimited team');

    // refused BEFORE any write — no invite, no login, no membership for the sixth person
    expect(OwnerInvite::query()->count())->toBe($invites)
        ->and(User::query()->count())->toBe($users)
        ->and(User::query()->where('email', $email)->exists())->toBeFalse();
});

it('⚠️ VY-21 — owners never take a place: an OWNER invite goes out with every staff place taken', function () {
    vy21Org();
    for ($i = 0; $i < 4; $i++) {
        vy21Invite();
    }
    expect(TeamSeats::used())->toBe(5);

    $result = vy21Invite('owner');
    expect($result['invite']->role)->toBe('owner')
        ->and(TeamSeats::used())->toBe(5);   // …and an owner with a membership is still not a seat
});

it('⚠️ VY-21 — sending an open invite AGAIN at the limit works: it refreshes a place, it does not take another', function () {
    vy21Org();
    $emails = [];
    for ($i = 0; $i < 4; $i++) {
        $emails[] = $email = 'vy21-re-'.$i.'-'.Str::lower(Str::random(6)).'@probe.test';
        vy21Invite('manager', $email);
    }

    $again = vy21Invite('manager', $emails[0]);
    expect($again['invite']->status)->toBe('pending')->and(TeamSeats::used())->toBe(5);
});

it('⚠️ VY-21 — the free TRIAL and PRO are unlimited: the sixth and seventh staff invites go out', function (string $plan, string $status) {
    vy21Org($plan, $status);
    expect(TeamSeats::limit())->toBeNull();

    for ($i = 0; $i < 6; $i++) {
        vy21Invite();
    }
    expect(TeamSeats::used())->toBe(7);
})->with([
    'trial (on the Pro plan row)' => ['pro_monthly', 'trialing'],
    'trial on an Essential row — the trial is unlimited whatever plan it points at' => ['essential_monthly', 'trialing'],
    'Pro, paid' => ['pro_monthly', 'active'],
]);

it('⚠️ VY-21 — an organisation already OVER the limit keeps everyone; it only cannot add', function () {
    ['s' => $s] = vy21Org();
    $staff = [];
    for ($i = 0; $i < 6; $i++) {   // seven staff — as after a downgrade from Pro
        $staff[] = operatorUser($s, [], 'Front Desk');
    }
    expect(TeamSeats::used())->toBe(7);

    expect(fn () => vy21Invite())->toThrow(TeamLimitReached::class);

    // nobody was removed: every one of the seven still holds a membership and a role
    foreach ($staff as $u) {
        expect(Membership::query()->where('user_id', $u->id)->where('status', 'active')->exists())->toBeTrue();
    }
    expect(TeamSeats::used())->toBe(7);
});

it('⚠️⚠️ VY-21 — the Roles page: a FIRST staff role is refused at the limit; another role for existing staff is not', function () {
    ['s' => $s, 'admin' => $admin] = vy21Org();
    $frontDesk = operatorUser($s, [], 'Front Desk');
    for ($i = 0; $i < 3; $i++) {
        operatorUser($s, [], 'Housekeeping');
    }
    expect(TeamSeats::used())->toBe(5);

    // a member with NO back-office role (an owner's membership) — giving them one would make a sixth staff member
    $member = User::factory()->create(['status' => 'active']);
    Membership::create(['organization_id' => $s['org']->id, 'user_id' => $member->id, 'status' => 'active']);

    expect(fn () => app(RoleAssignmentService::class)->assign($admin, $member, 'Accountant'))
        ->toThrow(RoleAssignmentException::class, 'Move to Pro for an unlimited team');

    // a second role for someone who is already staff takes no new place
    app(RoleAssignmentService::class)->assign($admin, $frontDesk, 'Accountant');
    expect(TeamSeats::used())->toBe(5);
});

it('⚠️ VY-21 — the refusal reaches the operator as its own sentence on the Owners page, not "can\'t be invited"', function () {
    ['admin' => $admin] = vy21Org();
    for ($i = 0; $i < 4; $i++) {
        vy21Invite();
    }

    $this->actingAs($admin)->post('/app/owners/invite', [
        'current_password' => 'password', 'name' => 'Sixth Person',
        'email' => 'vy21-http-'.Str::lower(Str::random(6)).'@probe.test', 'role' => 'accountant',
    ])->assertRedirect()->assertSessionHas('owners_error', fn (string $m): bool => str_contains($m, 'Essential')
        && str_contains($m, 'up to 5 team members') && str_contains($m, 'Move to Pro'));
});

it('⚠️ VY-21 — the billing page counts staff the way the limit does: owners are not "team members"', function () {
    ['s' => $s, 'admin' => $admin] = vy21Org();
    vy21Invite();                              // an open staff invite — a place
    vy21Invite('owner');                       // an owner invite — not a place
    vy21Invite()['invite']->forceFill(['status' => 'revoked'])->save();   // a cancelled (revoked) staff invite — no longer a place
    $owner = User::factory()->create(['status' => 'active']);   // an owner's bare membership — not a place
    Membership::create(['organization_id' => $s['org']->id, 'user_id' => $owner->id, 'status' => 'active']);

    expect(TeamSeats::used())->toBe(2);
    $this->actingAs($admin)->get('/app/billing')->assertOk()->assertSee('2 of 5');
});
