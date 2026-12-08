<?php

declare(strict_types=1);

// Release 2 · A9 (2026-12-08, his answer: "reconcile hourly, safe repairs only, never move money") — `billing:reconcile --repair`
// settles a card payment Stripe says is PAID that is still pending here (its webhook never landed), through the webhook's own path
// (FolioService::settleFromCheckoutPage, so the A4 amount check applies), and leaves a trace; everything else stays a finding.
// Tests: ReconcileRepairTest (+ BillingReconciliationTest's READ-ONLY test). ⚠️ Not mutated here: the closure's own
// `if (! settleFromCheckoutPage(...))` — a second layer no case reaches today (the "complete / paid" guard above it is the first),
// kept so a repair is never counted for a settlement that did not happen.

$t = 'tests/Feature/ReconcileRepairTest.php';
$rec = 'app/Support/Reconciliation/BillingReconciler.php';
$cmd = 'app/Console/Commands/ReconcileBilling.php';

return [
    ['id' => 'R2-RECON-M1', 'name' => 'The repair runs without --repair', 'file' => $rec,
        'old' => '            if (! $repair) {',
        'new' => '            if (false) {',
        'tests' => [['file' => $t, 'filter' => 'without --repair the command writes nothing']]],
    ['id' => 'R2-RECON-M2', 'name' => 'A page complete but NOT paid is settled as if paid', 'file' => $rec,
        'old' => "            if (\$page->status !== 'complete' || \$page->paymentStatus !== 'paid') {",
        'new' => '            if (false) {',
        'tests' => [['file' => $t, 'filter' => 'complete but NOT paid']]],
    ['id' => 'R2-RECON-M3', 'name' => 'A page paid in the other Stripe mode is settled', 'file' => $rec,
        'old' => '            if ($payment->livemode !== null && $page->livemode !== null && $payment->livemode !== $page->livemode) {',
        'new' => '            if (false) {',
        'tests' => [['file' => $t, 'filter' => 'OTHER Stripe mode']]],
    ['id' => 'R2-RECON-M4', 'name' => 'A page still in flight (younger than 15 minutes) is examined', 'file' => $rec,
        'old' => "            ->where('created_at', '<=', now()->subMinutes(self::PAID_AT_STRIPE_AFTER_MINUTES))\n",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => 'younger than 15 minutes']]],
    ['id' => 'R2-RECON-M5', 'name' => 'A payment held for a person (A4) is examined again every hour', 'file' => $rec,
        'old' => "            ->whereNull('confirmation_mismatch_at')->whereNotNull('metadata->checkout_session_id')",
        'new' => "            ->whereNotNull('metadata->checkout_session_id')",
        'tests' => [['file' => $t, 'filter' => 'DIFFERENT amount']]],
    ['id' => 'R2-RECON-M6', 'name' => "The repair settles without Stripe's amount (the A4 check skipped)", 'file' => $rec,
        'old' => '$page->livemode, $page->amountTotal, $page->currency)) {',
        'new' => '$page->livemode, null, null)) {',
        'tests' => [['file' => $t, 'filter' => 'DIFFERENT amount']]],
    ['id' => 'R2-RECON-M7', 'name' => 'The repair leaves no audit row', 'file' => $rec,
        'old' => "                    app(AuditEventRecorder::class)->record('payment.reconciled',",
        'new' => "                    false && app(AuditEventRecorder::class)->record('payment.reconciled',",
        'tests' => [['file' => $t, 'filter' => 'Stripe says PAID, still pending here']]],
    ['id' => 'R2-RECON-M8', 'name' => 'The run row does not count its repairs', 'file' => $cmd,
        'old' => "            'repaired' => \$repaired,\n",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => 'Stripe says PAID, still pending here']]],
    ['id' => 'R2-RECON-M9', 'name' => 'A page the guest has not paid yet is reported', 'file' => $rec,
        'old' => "            if (\$page->status === 'open') {",
        'new' => '            if (false) {',
        'tests' => [['file' => $t, 'filter' => 'a page the guest has not paid yet agrees']]],
    ['id' => 'R2-RECON-M10', 'name' => 'A page Stripe cannot be asked about is not reported', 'file' => $rec,
        'old' => "                \$unchecked[] = ['subject' => \$subject, 'detail' => 'Stripe could not be asked about its page ('.class_basename(\$e).')'];",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => 'cannot be asked about is UNCHECKED']]],
    ['id' => 'R2-RECON-M11', 'name' => 'The command always repairs, even when run by hand without --repair', 'file' => $cmd,
        'old' => "            \$results = \$reconciler->run((bool) \$this->option('repair'));",
        'new' => '            $results = $reconciler->run(true);',
        'tests' => [['file' => $t, 'filter' => 'without --repair the command writes nothing']]],
    ['id' => 'R2-RECON-M12', 'name' => 'The command never repairs, even with --repair', 'file' => $cmd,
        'old' => "            \$results = \$reconciler->run((bool) \$this->option('repair'));",
        'new' => '            $results = $reconciler->run(false);',
        'tests' => [['file' => $t, 'filter' => 'Stripe says PAID, still pending here']]],
    ['id' => 'R2-RECON-M13', 'name' => 'The reconciliation runs once a day, not hourly', 'file' => 'routes/console.php',
        'old' => "Schedule::command('billing:reconcile --repair')->hourly()->withoutOverlapping();",
        'new' => "Schedule::command('billing:reconcile --repair')->dailyAt('04:00')->withoutOverlapping();",
        'tests' => [['file' => $t, 'filter' => 'runs every hour']]],
    ['id' => 'R2-RECON-M14', 'name' => 'The scheduled run only reports (no --repair)', 'file' => 'routes/console.php',
        'old' => "Schedule::command('billing:reconcile --repair')->hourly()->withoutOverlapping();",
        'new' => "Schedule::command('billing:reconcile')->hourly()->withoutOverlapping();",
        'tests' => [['file' => $t, 'filter' => 'runs every hour']]],
];
