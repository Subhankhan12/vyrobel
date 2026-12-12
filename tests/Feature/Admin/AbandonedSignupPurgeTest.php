<?php

declare(strict_types=1);

use App\Mail\AbandonedSignupWarningMail;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\PlatformAdminAction;
use App\Services\BillingService;
use App\Services\Platform\AbandonedSignupPurge;
use App\Support\Platform\PlatformCustomers;
use App\Support\Platform\TenantLifecycle;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

/**
 * 2026-12-12 — DEC-5 "C" (his ruling 2026-11-13 "B now, C later"; built on his word of 2026-12-12): the AUTOMATIC clean-up of
 * abandoned signups. Warn first (only while mail really sends), delete `grace_days` later through the console's own guarded
 * delete if still abandoned; never an internal, locked or protected organisation; SWITCHED OFF unless config says so.
 */
function purgeWorld(int $ageDays = 40, array $org = []): Organization
{
    $s = seedScenario(1);
    // ⚠️ array_merge, never `+`: with `+` the LEFT value wins, and the "internal" fixture silently stayed a customer
    $s['org']->forceFill(array_merge(['created_at' => now()->subDays($ageDays), 'is_internal' => false], $org))->save();
    operatorUser($s);
    DB::table('users')->whereIn('id', DB::table('organization_user')->where('organization_id', $s['org']->id)->pluck('user_id'))
        ->update(['email_verified_at' => null, 'last_login_at' => null]);

    return $s['org']->fresh();
}

function purgeOn(): void
{
    config(['platform.abandoned_purge.enabled' => true, 'platform.abandoned_purge.grace_days' => 14]);
    emailIsBeingSent();
}

function purgeRun(bool $dry = false, ?CarbonImmutable $now = null): array
{
    return app(AbandonedSignupPurge::class)->run($dry, $now);
}

it('⚠️⚠️ ships SWITCHED OFF — the scheduled run does nothing, and the switch is a literal, not a server setting', function () {
    Mail::fake();
    $org = purgeWorld();
    emailIsBeingSent();

    expect(config('platform.abandoned_purge.enabled'))->toBeFalse()
        ->and(file_get_contents(config_path('platform.php')))->toContain("'abandoned_purge' => [\n        'enabled' => false,");
    $r = purgeRun();
    expect($r['enabled'])->toBeFalse()->and($r['warned'])->toBe(0);
    Mail::assertNothingSent();
    expect($org->fresh()->abandoned_warned_at)->toBeNull();

    Artisan::call('signups:purge-abandoned');
    expect(Artisan::output())->toContain('switched off');
    // the console's bucket still says nothing is removed automatically — true while it is off
    expect(PlatformCustomers::bucketDefinition('abandoned'))->toBe(__('php/support/platform/platform_customers.bucket_abandoned_definition'));
});

it('warns an abandoned customer once, by email, and records it — and nobody else', function () {
    Mail::fake();
    purgeOn();
    $abandoned = purgeWorld();
    $young = purgeWorld(10);
    $internal = purgeWorld(40, ['is_internal' => true]);
    $locked = purgeWorld(40, ['lifecycle_lock' => TenantLifecycle::LOCK_CONFIRM]);
    $named = purgeWorld(40, ['name' => 'Vyrobel Test Workspace']);
    $suspended = purgeWorld(40, ['status' => TenantLifecycle::SUSPENDED]);
    $verified = purgeWorld();
    DB::table('users')->whereIn('id', DB::table('organization_user')->where('organization_id', $verified->id)->pluck('user_id'))->update(['email_verified_at' => now()]);

    purgeRun();

    expect($abandoned->fresh()->abandoned_warned_at)->not->toBeNull();
    foreach (['young' => $young, 'internal' => $internal, 'locked' => $locked, 'protected name' => $named, 'suspended' => $suspended, 'verified' => $verified] as $why => $untouched) {
        expect($untouched->fresh()?->abandoned_warned_at)->toBeNull("never warned: the {$why} one");
    }
    $people = DB::table('organization_user')->where('organization_id', $abandoned->id)->where('status', 'active')->count();
    Mail::assertSent(AbandonedSignupWarningMail::class, $people);
    Mail::assertSent(AbandonedSignupWarningMail::class, fn (AbandonedSignupWarningMail $m): bool => $m->workspace === $abandoned->name);
    expect(PlatformAdminAction::query()->where('action', 'platform.customer.abandoned_warned')->where('target_id', $abandoned->id)->whereNull('platform_admin_id')->exists())->toBeTrue();

    // a second run does not warn again
    purgeRun();
    Mail::assertSent(AbandonedSignupWarningMail::class, $people);
    // and the console says the clean-up is on
    expect(PlatformCustomers::bucketDefinition('abandoned'))->toBe(__('php/support/platform/platform_customers.bucket_abandoned_definition_auto'));
});

it('⚠️ warns nobody — and so can delete nobody — while mail does not really send', function () {
    Mail::fake();
    config(['platform.abandoned_purge.enabled' => true]);   // switched on, but email is NOT being sent
    $org = purgeWorld();

    $r = purgeRun();
    expect($r['sending'])->toBeFalse()->and($r['warned'])->toBe(0)->and($r['deleted'])->toBe(0);
    Mail::assertNothingSent();
    expect($org->fresh()->abandoned_warned_at)->toBeNull();
});

it('deletes only after the notice period, through the console’s own delete, and writes it to the ledger as automatic', function () {
    Mail::fake();
    purgeOn();
    $due = purgeWorld();
    $due->forceFill(['abandoned_warned_at' => now()->subDays(15)])->save();
    $notYet = purgeWorld();
    $notYet->forceFill(['abandoned_warned_at' => now()->subDays(10)])->save();

    $r = purgeRun();

    expect(Organization::withTrashed()->whereKey($due->id)->exists())->toBeFalse()
        ->and(Organization::query()->whereKey($notYet->id)->exists())->toBeTrue()
        ->and($r['deleted'])->toBeGreaterThanOrEqual(1);
    $deleted = PlatformAdminAction::query()->where('action', 'platform.customer.deleted')->where('target_id', $due->id)->first();
    expect($deleted)->not->toBeNull()
        ->and($deleted->platform_admin_id)->toBeNull()
        ->and($deleted->reason)->toBe(AbandonedSignupPurge::REASON)
        ->and($deleted->meta['automatic'] ?? null)->toBeTrue();
});

it('withdraws the warning and keeps the workspace when someone signs in after it', function () {
    Mail::fake();
    purgeOn();
    $org = purgeWorld();
    $org->forceFill(['abandoned_warned_at' => now()->subDays(20)])->save();
    DB::table('users')->whereIn('id', DB::table('organization_user')->where('organization_id', $org->id)->pluck('user_id'))->update(['last_login_at' => now()]);

    purgeRun();

    expect(Organization::query()->whereKey($org->id)->exists())->toBeTrue()
        ->and($org->fresh()->abandoned_warned_at)->toBeNull();
});

it('⚠️ the delete step checks AGAIN — someone who signs in between the list and the deletion keeps the workspace (its own layer)', function () {
    // the run's list already leaves a signed-in workspace out; this calls the delete step itself, as a race would reach it
    Mail::fake();
    purgeOn();
    $org = purgeWorld();
    $org->forceFill(['abandoned_warned_at' => now()->subDays(20)])->save();
    DB::table('users')->whereIn('id', DB::table('organization_user')->where('organization_id', $org->id)->pluck('user_id'))->update(['last_login_at' => now()]);

    $purge = app(AbandonedSignupPurge::class);
    $deleted = (fn (Organization $o): bool => $this->delete($o))->call($purge, $org->fresh());

    expect($deleted)->toBeFalse()
        ->and(Organization::query()->whereKey($org->id)->exists())->toBeTrue()
        ->and($org->fresh()->status)->not->toBe(TenantLifecycle::SUSPENDED);
});

it('leaves an organisation exactly as it was when the delete refuses it (live Stripe billing) — nothing deleted', function () {
    Mail::fake();
    purgeOn();
    $org = purgeWorld();
    $org->forceFill(['abandoned_warned_at' => now()->subDays(20)])->save();
    $before = $org->fresh()->status;
    app(BillingService::class)->ensurePlans();
    app(TenantContext::class)->forOrganization((string) $org->id, fn () => DB::table('subscriptions')->insert([
        'id' => (string) Str::ulid(), 'organization_id' => (string) $org->id, 'plan_id' => Plan::query()->firstOrFail()->getKey(), 'status' => 'active',
        'stripe_subscription_id' => 'sub_purge_refusal', 'stripe_customer_id' => 'cus_purge', 'current_period_end' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now(),
    ]));

    $r = purgeRun();

    $after = Organization::query()->whereKey($org->id)->first();
    expect($after)->not->toBeNull()
        ->and($after->status)->toBe($before)                      // the automatic suspension was undone
        ->and($r['refused'])->toBeGreaterThanOrEqual(1);
    expect(PlatformAdminAction::query()->where('action', 'platform.customer.delete.failed')->where('target_id', $org->id)->exists())->toBeTrue();
});

it('a dry run names what it would warn and delete, and changes nothing', function () {
    Mail::fake();
    purgeOn();
    $warn = purgeWorld();
    $delete = purgeWorld();
    $delete->forceFill(['abandoned_warned_at' => now()->subDays(30)])->save();

    $r = purgeRun(true);

    expect($r['would_warn'])->toContain((string) $warn->id)
        ->and($r['would_delete'])->toContain((string) $delete->id)
        ->and($warn->fresh()->abandoned_warned_at)->toBeNull()
        ->and(Organization::query()->whereKey($delete->id)->exists())->toBeTrue();
    Mail::assertNothingSent();

    Artisan::call('signups:purge-abandoned', ['--dry-run' => true]);
    expect(Artisan::output())->toContain('[dry run — nothing changed]')->toContain('would delete '.$delete->id);
});

it('the warning names the workspace, the date and the one thing that keeps it, in the reader’s language', function () {
    $mail = new AbandonedSignupWarningMail('Seaside Rooms', CarbonImmutable::parse('2027-01-20'), 'Ada');
    $html = $mail->render();
    expect($html)->toContain('Seaside Rooms')->toContain('Ada')->toContain('20 Jan 2027')
        ->toContain(__('php/mail/abandoned_signup_warning_mail.button'))->toContain(route('login'));
    expect($mail->envelope()->subject)->toContain('20 Jan 2027');
    expect($html)->not->toContain('@section')->not->toContain('{{')->not->toContain('@extends');   // no raw Blade reached the reader
});
