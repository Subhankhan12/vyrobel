<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Mail\AbandonedSignupWarningMail;
use App\Models\Organization;
use App\Models\User;
use App\Support\Mail\MailSafetyGuard;
use App\Support\Platform\PlatformAuditLogger;
use App\Support\Platform\PlatformCustomers;
use App\Support\Platform\TenantLifecycle;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * DEC-5 "C" (his ruling 2026-11-13 "B now, C later"; built on his word of 2026-12-12) — the AUTOMATIC clean-up of abandoned signups.
 *
 * Two steps, never one:
 *   1. WARN   — a real customer organisation in PlatformCustomers' "abandoned" bucket (older than 30 days, nobody confirmed an email,
 *               nobody ever signed in) gets one email to each of its people: it will be deleted on <date> unless someone signs in.
 *               Only while mail really SENDS (MailSafetyGuard::sendingNow) — a warning that cannot leave is no warning, so nothing
 *               is warned and nothing can be deleted. `organizations.abandoned_warned_at` records it.
 *   2. DELETE — warned at least `grace_days` ago AND still abandoned (checked again, now): suspended, then deleted through the
 *               console's own OrganizationDeletion — its locks, its refusals (money records, another organisation's records
 *               pointing in), its transaction and its proof. Each step is written to the console ledger with no admin and the
 *               reason "automatic".
 *
 * ⚠️⚠️ WHAT IT NEVER TOUCHES: an internal organisation (`is_internal` — every one on production today), a locked one
 *    (`TenantLifecycle::lockFor` — the baseline tenant, `confirm`), one named like the two protected organisations, one already
 *    suspended or archived (a person's decision is never overtaken), and one that stopped being abandoned (its warning is cleared).
 * ⚠️⚠️ SWITCHED OFF unless `config('platform.abandoned_purge.enabled')` — a literal, on his word only. `$dryRun` reports what it
 *    would do and changes, sends and deletes nothing.
 */
final class AbandonedSignupPurge
{
    /** The two organisations no session may act on (RULES Part 1), by name — in case one ever loses its internal flag. */
    public const PROTECTED_NAMES = ['Vyrobel Internal', 'Vyrobel Test Workspace'];

    public const REASON = 'Automatic: an abandoned signup (DEC-5) — warned, and still unused after the notice period';

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PlatformCustomers $customers,
        private readonly OrganizationDeletion $deletion,
        private readonly PlatformAuditLogger $audit,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('platform.abandoned_purge.enabled', false);
    }

    public static function graceDays(): int
    {
        return max(1, (int) config('platform.abandoned_purge.grace_days', 14));
    }

    /**
     * @return array{enabled: bool, sending: bool, abandoned: int, warned: int, deleted: int, refused: int, cleared: int, would_warn: list<string>, would_delete: list<string>}
     */
    public function run(bool $dryRun = false, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $out = ['enabled' => self::enabled(), 'sending' => MailSafetyGuard::sendingNow(), 'abandoned' => 0, 'warned' => 0, 'deleted' => 0,
            'refused' => 0, 'cleared' => 0, 'would_warn' => [], 'would_delete' => []];
        if (! $out['enabled'] && ! $dryRun) {
            return $out;
        }

        $abandoned = $this->lifted(fn (): array => $this->abandonedIds());
        $out['abandoned'] = count($abandoned);

        // a warned organisation that is no longer abandoned (someone signed in, confirmed an email) — its warning is withdrawn
        $stale = $this->lifted(fn (): array => Organization::query()->withTrashed()->whereNotNull('abandoned_warned_at')
            ->whereNotIn('id', $abandoned === [] ? [''] : $abandoned)->pluck('id')->map(fn ($id): string => (string) $id)->all());
        $out['cleared'] = count($stale);
        if (! $dryRun && $stale !== []) {
            $this->lifted(fn () => Organization::query()->withTrashed()->whereIn('id', $stale)->update(['abandoned_warned_at' => null]));
        }

        $cutoff = $now->subDays(self::graceDays());
        foreach ($abandoned as $id) {
            /** @var Organization|null $org */
            $org = $this->lifted(fn () => Organization::query()->whereKey($id)->first());
            if ($org === null) {
                continue;
            }
            $warnedAt = $org->abandoned_warned_at !== null ? CarbonImmutable::parse((string) $org->abandoned_warned_at) : null;

            if ($warnedAt === null) {
                // ⚠️ the warning comes first, and only while mail really leaves — no warning, no deletion
                if (! $out['sending']) {
                    continue;
                }
                if ($dryRun) {
                    $out['would_warn'][] = $id;

                    continue;
                }
                if ($this->warn($org, $now)) {
                    $out['warned']++;
                }

                continue;
            }

            if ($warnedAt->greaterThan($cutoff)) {
                continue;   // still inside the notice period
            }
            if ($dryRun) {
                $out['would_delete'][] = $id;

                continue;
            }
            $this->delete($org) ? $out['deleted']++ : $out['refused']++;
        }

        return $out;
    }

    /**
     * The ids of every organisation this job may act on: the console's own "abandoned" bucket, real customers only, never locked,
     * never protected, never already suspended or archived.
     *
     * @return list<string>
     */
    public function abandonedIds(): array
    {
        $query = Organization::query()->customers()
            ->whereNull('lifecycle_lock')
            ->whereNotIn('name', self::PROTECTED_NAMES)
            ->whereNotIn('status', [TenantLifecycle::SUSPENDED, 'archived', 'cancelled']);
        $baseline = (string) config('security.baseline_tenant_guard', '');
        if ($baseline !== '') {
            $query->where('organizations.id', '!=', $baseline);
        }
        $this->customers->applyBucket($query, 'abandoned');

        return $query->orderBy('organizations.created_at')->pluck('organizations.id')->map(fn ($id): string => (string) $id)->all();
    }

    private function warn(Organization $org, CarbonImmutable $now): bool
    {
        $people = $this->people((string) $org->getKey());
        if ($people === []) {
            return false;
        }
        $deleteOn = $now->addDays(self::graceDays());
        $sent = 0;
        foreach ($people as $user) {
            try {
                Mail::to($user)->send(new AbandonedSignupWarningMail((string) $org->name, $deleteOn, (string) $user->name));
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }
        if ($sent === 0) {
            return false;   // nobody was told — nothing is recorded, so nothing can be deleted on the strength of it
        }

        $this->lifted(fn () => Organization::query()->whereKey($org->getKey())->update(['abandoned_warned_at' => $now]));
        $this->audit->record('platform.customer.abandoned_warned', ['recipients' => $sent, 'delete_on' => $deleteOn->toDateString()],
            'organization', (string) $org->getKey(), reason: self::REASON);

        return true;
    }

    private function delete(Organization $org): bool
    {
        $id = (string) $org->getKey();
        // checked again inside this run: still abandoned, still not locked, still not suspended by a person
        if (! in_array($id, $this->lifted(fn (): array => $this->abandonedIds()), true)) {
            return false;
        }
        try {
            $this->audit->record('platform.customer.suspend', ['from_status' => $org->status, 'automatic' => true], 'organization', $id, reason: self::REASON);
            $this->lifted(fn () => $org->forceFill(['suspended_from_status' => $org->status, 'status' => TenantLifecycle::SUSPENDED])->save());

            $this->audit->record('platform.customer.delete', ['name' => (string) $org->name, 'slug' => (string) $org->slug, 'automatic' => true], 'organization', $id, reason: self::REASON);
            $result = $this->lifted(fn (): array => $this->deletion->delete($org->fresh() ?? $org));
            $this->audit->record('platform.customer.deleted', ['name' => (string) $org->name, 'slug' => (string) $org->slug, 'automatic' => true,
                'records' => $result['records'] ?? null, 'tables' => $result['tables'] ?? null, 'users_deleted' => $result['users_deleted'] ?? null,
                'stripe' => $result['stripe'] ?? null, 'warnings' => $result['warnings'] ?? []], 'organization', $id, reason: self::REASON);

            return true;
        } catch (OrganizationDeletionRefused $e) {
            // refused (money records, another organisation's records pointing in …): nothing was deleted — it is put back as it was
            $this->restore($id);
            $this->audit->record('platform.customer.delete.failed', ['refused' => $e->getMessage(), 'automatic' => true], 'organization', $id, reason: self::REASON);

            return false;
        } catch (Throwable $e) {
            report($e);
            $this->restore($id);

            return false;
        }
    }

    /** A refused automatic deletion leaves the organisation as it was found (the suspension undone, the warning kept). */
    private function restore(string $id): void
    {
        $this->lifted(function () use ($id): void {
            $org = Organization::query()->withTrashed()->whereKey($id)->first();
            if ($org !== null && $org->status === TenantLifecycle::SUSPENDED) {
                $org->forceFill(['status' => $org->suspended_from_status ?: 'trialing', 'suspended_from_status' => null])->save();
            }
        });
    }

    /**
     * The people to warn: the organisation's account holders (staff and owners who sign in), never a guest.
     *
     * @return list<User>
     */
    private function people(string $organizationId): array
    {
        $ids = DB::table('organization_user')->where('organization_id', $organizationId)->where('status', 'active')->pluck('user_id')->all();

        return User::query()->whereIn('id', $ids)->whereNotNull('email')->get()->all();
    }

    /**
     * The tenant scope lifted, as every scheduled cross-organisation job lifts it. ⚠️ NOT the owner-scope lift: that one is for a
     * signed-in platform admin only (OwnerContext refuses anyone else), and nothing here reads an owner-scoped model — the
     * organisation row, `organization_user`, `users` and OrganizationDeletion's own table-level reads and deletes.
     */
    private function lifted(\Closure $callback): mixed
    {
        return $this->tenant->runAsSuperAdmin($callback);
    }
}
