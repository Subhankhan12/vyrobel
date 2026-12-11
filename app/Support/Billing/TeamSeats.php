<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Exceptions\Billing\TeamLimitReached;
use App\Models\Organization;
use App\Models\OwnerInvite;
use App\Support\Schedule\StaffRoster;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * VY-21 — THE TEAM LIMIT, ENFORCED. His ruling of 2026-12-10 (docs/memory/briefs/PRICE-AND-TEAM-LIMIT-2026-12-10.md):
 * on Essential a sixth staff member is refused with a message offering Pro; existing members are NEVER removed; Pro and
 * the free trial stay unlimited; property owners do not count.
 *
 * ⚠️ WHAT A SEAT IS — the ONE definition, read by the refusal and by the billing page's "N of 5":
 *    · a person with a back-office role in this organisation ({@see StaffRoster} — active membership ∩ a back-office role,
 *      so owners, whose membership carries no such role, are never counted), and
 *    · a staff invite still open (pending and not expired) — an invitee is given their role only on accepting, and an
 *      invite that did not hold a seat would let six invites go out to five seats.
 *
 * ⚠️ ONLY ADDING IS REFUSED. Nothing here removes anyone: an organisation already over the limit (a downgrade from Pro, or
 *    members added before 2026-12-10) keeps everyone and simply cannot add another until it is back under it.
 */
final class TeamSeats
{
    /** The invite roles that become staff (OwnerInviteService's staff map); an owner invite never takes a seat. */
    public const STAFF_INVITE_ROLES = ['manager', 'accountant'];

    /** The acting organisation's staff limit, or null when it has none (Pro, the trial, no subscription). */
    public static function limit(): ?int
    {
        return self::organization()?->planLimit('team');
    }

    /**
     * The seats in use: staff with a back-office role + open staff invites.
     *
     * @param  ?string  $exceptEmail  an address whose OWN open invite is not counted (a resend, or a role given to an invitee)
     */
    public static function used(?string $exceptEmail = null): int
    {
        $staff = count(app(StaffRoster::class)->staff());

        $invites = OwnerInvite::query()
            ->where('organization_id', (string) app(TenantContext::class)->id())
            ->whereIn('role', self::STAFF_INVITE_ROLES)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->when($exceptEmail !== null, fn ($q) => $q->where('email', '!=', Str::lower(trim((string) $exceptEmail))))
            ->count();

        return $staff + $invites;
    }

    /** Refuse — before anything is written — when one more staff member would go past the plan's limit. */
    public static function assertRoomForOneMore(?string $email = null): void
    {
        $limit = self::limit();

        if ($limit === null || self::used($email) < $limit) {
            return;
        }

        throw new TeamLimitReached(trans_choice('php/support/billing/team_seats.limit_reached', $limit, [
            'plan' => (string) (self::organization()?->currentSubscription()?->plan->name ?? ''),
            'limit' => $limit,
        ]));
    }

    private static function organization(): ?Organization
    {
        $id = app(TenantContext::class)->id();

        return $id === null ? null : Organization::query()->find($id);
    }
}
