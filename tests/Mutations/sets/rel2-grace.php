<?php

declare(strict_types=1);

// Release 2 · A7 (2026-12-08, his answer: "7-day grace, then read-only") — a failed subscription payment. The grace clock at the
// model, full access inside it, read-only (never the paywall) after it, the storefront open then closed, the way back through the
// open invoice (never a second subscription), and the reminders on days 0, 3 and 6. Tests: SubscriptionGraceTest.

$t = 'tests/Feature/SubscriptionGraceTest.php';
$model = 'app/Models/Subscription.php';
$status = 'app/Support/Billing/SubscriptionStatus.php';
$cmd = 'app/Console/Commands/SendPaymentFailedReminders.php';
$shell = 'resources/views/components/operator/shell.blade.php';
$ctl = 'app/Http/Controllers/Operator/BillingActionController.php';

return [
    ['id' => 'R2-GRACE-M1', 'name' => 'The grace clock never starts', 'file' => $model,
        'old' => "if (\$subscription->status === 'past_due' && \$subscription->past_due_since === null) {",
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'a failed invoice starts the 7-day grace']]],
    ['id' => 'R2-GRACE-M2', 'name' => 'A failed retry restarts the grace', 'file' => $model,
        'old' => "if (\$subscription->status === 'past_due' && \$subscription->past_due_since === null) {",
        'new' => "if (\$subscription->status === 'past_due') {",
        'tests' => [['file' => $t, 'filter' => 'a failed invoice starts the 7-day grace']]],
    ['id' => 'R2-GRACE-M3', 'name' => 'The grace clock is never cleared by the payment', 'file' => $model,
        'old' => "} elseif (\$subscription->status !== 'past_due' && (\$subscription->past_due_since !== null || \$subscription->past_due_notices !== null)) {",
        'new' => '} elseif (false) {',
        'tests' => [['file' => $t, 'filter' => 'a failed invoice starts the 7-day grace']]],
    ['id' => 'R2-GRACE-M4', 'name' => 'Eight days of grace instead of seven', 'file' => $status,
        'old' => 'public const GRACE_DAYS = 7;',
        'new' => 'public const GRACE_DAYS = 8;',
        'tests' => [['file' => $t, 'filter' => 'a failed invoice starts the 7-day grace']]],
    ['id' => 'R2-GRACE-M5', 'name' => 'No access during the grace (the old rule)', 'file' => $status,
        'old' => 'return $this->onTrial() || $this->active() || $this->inGrace();',
        'new' => 'return $this->onTrial() || $this->active();',
        'tests' => [['file' => $t, 'filter' => 'INSIDE the grace: full access']]],
    ['id' => 'R2-GRACE-M6', 'name' => 'The grace never ends', 'file' => $status,
        'old' => 'return $this->graceEndsAt()?->isFuture() === true;',
        'new' => 'return $this->pastDue();',
        'tests' => [['file' => $t, 'filter' => 'PAST the grace: the app stays open READ-ONLY']]],
    ['id' => 'R2-GRACE-M7', 'name' => 'Past the grace is the paywall again', 'file' => 'app/Http/Middleware/EnsureSubscriptionActive.php',
        'old' => 'if ($organization->billingStatus()->pastDueReadOnly()) {',
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'PAST the grace: the app stays open READ-ONLY']]],
    ['id' => 'R2-GRACE-M8', 'name' => 'Past the grace, writes are allowed', 'file' => 'app/Support/Operator/OperatorWorkspace.php',
        'old' => 'return $organization?->billingStatus()->pastDueReadOnly() === true ? self::READ_ONLY_PAYMENT_FAILED : null;',
        'new' => 'return null;',
        'tests' => [['file' => $t, 'filter' => 'PAST the grace: the app stays open READ-ONLY']]],
    ['id' => 'R2-GRACE-M9', 'name' => 'No warning banner during the grace', 'file' => $shell,
        'old' => '@elseif ($__graceEnds !== null)',
        'new' => '@elseif (false)',
        'tests' => [['file' => $t, 'filter' => 'INSIDE the grace: full access']]],
    ['id' => 'R2-GRACE-M10', 'name' => 'The read-only banner links Billing for someone Billing refuses', 'file' => $shell,
        'old' => "                @if (auth()->user()?->can('billing.manage'))\n                    <a class=\"vy-ro-cta\" href=\"{{ route('app.billing') }}\">{{ \$__roReason ===",
        'new' => "                @if (true)\n                    <a class=\"vy-ro-cta\" href=\"{{ route('app.billing') }}\">{{ \$__roReason ===",
        'tests' => [['file' => $t, 'filter' => 'a member without billing.manage sees the read-only banner']]],
    ['id' => 'R2-GRACE-M11', 'name' => 'A second subscription is opened beside the past-due one', 'file' => 'app/Services/BillingService.php',
        'old' => 'if ($subscription !== null && (new SubscriptionStatus($subscription))->pastDue()) {',
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'a SECOND subscription is refused while one is past due']]],
    ['id' => 'R2-GRACE-M12', 'name' => 'Billing shows the plan list to a past-due workspace', 'file' => 'resources/views/livewire/operator/billing.blade.php',
        'old' => "@if (\$status['past_due'])",
        'new' => '@if (false)',
        'tests' => [['file' => $t, 'filter' => 'Billing offers the OPEN INVOICE, not the plan list']]],
    ['id' => 'R2-GRACE-M13', 'name' => '"Pay" opens an invoice page for a workspace that is not past due', 'file' => $ctl,
        'old' => "if (\$subscription === null || ! (new SubscriptionStatus(\$subscription))->pastDue() || ! is_string(\$subscriptionId) || \$subscriptionId === '') {",
        'new' => "if (\$subscription === null || ! is_string(\$subscriptionId) || \$subscriptionId === '') {",
        'tests' => [['file' => $t, 'filter' => 'for a workspace that is NOT past due goes nowhere']]],
    ['id' => 'R2-GRACE-M14', 'name' => '"Pay" with no open invoice redirects nowhere useful', 'file' => $ctl,
        'old' => '        if ($url === null) {',
        'new' => '        if (false) {',
        'tests' => [['file' => $t, 'filter' => 'with no open invoice at Stripe']]],
    ['id' => 'R2-GRACE-M15', 'name' => 'A reminder is sent again on every hourly run', 'file' => $cmd,
        'old' => '            if (in_array($due, $done, true)) {',
        'new' => '            if (false) {',
        'tests' => [['file' => $t, 'filter' => 'reminders go out on days 0, 3 and 6 of the grace']]],
    ['id' => 'R2-GRACE-M16', 'name' => 'A reminder goes to people who cannot renew', 'file' => $cmd,
        'old' => "return \$user->hasPermissionTo('billing.manage');",
        'new' => 'return true;',
        'tests' => [['file' => $t, 'filter' => 'reminders go out on days 0, 3 and 6 of the grace']]],
    ['id' => 'R2-GRACE-M17', 'name' => 'A missed run sends the earliest reminder, not the latest', 'file' => $cmd,
        'old' => '$due = max(array_values(array_filter(self::REMINDER_DAYS, fn (int $d): bool => $d <= $day)) ?: [0]);',
        'new' => '$due = min(array_values(array_filter(self::REMINDER_DAYS, fn (int $d): bool => $d <= $day)) ?: [0]);',
        'tests' => [['file' => $t, 'filter' => 'a run that missed days sends only the LATEST reminder']]],
    ['id' => 'R2-GRACE-M18', 'name' => 'Reminders continue past the grace', 'file' => $cmd,
        'old' => 'if (! $status->inGrace() || $readOnlyFrom === null || $subscription->past_due_since === null) {',
        'new' => 'if ($readOnlyFrom === null || $subscription->past_due_since === null) {',
        'tests' => [['file' => $t, 'filter' => 'past the grace nothing is sent']]],
];
