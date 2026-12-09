<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\SubscriptionPaymentFailedMail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Billing\SubscriptionStatus;
use App\Support\Operator\OperatorWorkspace;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Release 2 · A7 (2026-12-08, his answer: a failed payment gets a 7-day grace, then read-only) — the reminders inside the grace.
 *
 * For every organisation whose CURRENT subscription is past due and still inside its grace ({@see SubscriptionStatus::inGrace()}),
 * the people who can renew it (an active member holding `billing.manage` in that organisation) are emailed on day 0, 3 and 6 of
 * the grace — each day once, recorded in `subscriptions.past_due_notices`. A run that missed a day sends only the latest one due
 * (never a burst of three). Nothing is sent once the payment goes through (the model clears the clock) or the grace is over (the
 * banner says it then). Hourly, so day 0 goes out within the hour of the failure.
 *
 * ⚠️ The mail goes through the ordinary mailer: production's mail is OFF today (OPEN F13/F15), so there it is only logged. The
 *    in-app banner ({@see OperatorWorkspace::paymentGraceEndsAt()}) is what every user sees regardless.
 */
class SendPaymentFailedReminders extends Command
{
    /** The days of the grace a reminder goes out on (day 0 = the day the payment failed). */
    public const REMINDER_DAYS = [0, 3, 6];

    protected $signature = 'billing:payment-failed-reminders';

    protected $description = 'Email whoever can renew a past-due subscription on days 0, 3 and 6 of its 7-day grace (each once).';

    public function handle(TenantContext $tenant): int
    {
        /** @var list<Subscription> $pastDue */
        $pastDue = $tenant->runAsSuperAdmin(fn (): array => Subscription::query()
            ->where('status', 'past_due')->whereNotNull('past_due_since')->get()->all());

        $sent = 0;
        foreach ($pastDue as $subscription) {
            $status = new SubscriptionStatus($subscription);
            $readOnlyFrom = $status->graceEndsAt();
            if (! $status->inGrace() || $readOnlyFrom === null || $subscription->past_due_since === null) {
                continue;
            }

            $organization = $tenant->runAsSuperAdmin(fn (): ?Organization => Organization::query()->find($subscription->organization_id));
            if ($organization === null || $tenant->runAsSuperAdmin(fn () => $organization->currentSubscription()?->getKey()) !== $subscription->getKey()) {
                continue;   // an old row, or an organisation that is gone
            }

            $day = (int) floor(abs($subscription->past_due_since->diffInDays(now())));
            $due = max(array_values(array_filter(self::REMINDER_DAYS, fn (int $d): bool => $d <= $day)) ?: [0]);
            /** @var list<int> $done */
            $done = array_map('intval', (array) ($subscription->past_due_notices ?? []));
            if (in_array($due, $done, true)) {
                continue;
            }

            foreach ($this->renewers((string) $organization->getKey()) as $user) {
                $email = (string) $user->email;
                if ($email === '') {
                    continue;
                }
                Mail::to($email)->locale($user->preferredLocale())->send(new SubscriptionPaymentFailedMail($organization, $readOnlyFrom, $due));
                $sent++;
            }

            $tenant->forOrganization((string) $organization->getKey(), fn () => $subscription->forceFill(['past_due_notices' => [...$done, $due]])->save());
        }

        $this->info("Payment-failed reminders sent: {$sent}");

        return self::SUCCESS;
    }

    /**
     * The organisation's active members who hold `billing.manage` there (roles are team-scoped: team = organisation).
     *
     * @return list<User>
     */
    private function renewers(string $organizationId): array
    {
        $userIds = Membership::query()   // a tenancy-linking pivot: no tenant scope to drop
            ->where('organization_id', $organizationId)->where('status', 'active')->pluck('user_id');

        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($organizationId);

        try {
            return User::query()->whereIn('id', $userIds)->get()
                ->filter(function (User $user): bool {
                    try {
                        return $user->hasPermissionTo('billing.manage');
                    } catch (Throwable) {
                        return false;   // the permission is not defined for this guard — nobody holds it
                    }
                })->values()->all();
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }
}
