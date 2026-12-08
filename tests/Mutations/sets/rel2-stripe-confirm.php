<?php

declare(strict_types=1);

// Release 2 · A4 (2026-12-08): Stripe's "payment succeeded" is checked against the pending payment it settles — a different amount
// or currency settles nothing (the payment stays pending, flagged, recorded once, the delivery `failed`, answered 202), the unpaid
// sweep never releases that booking, the reconciliation lists it, and the status is re-read inside the row lock.
// The tests are in StripePaymentConfirmationTest. ⚠️ Not mutated: `adaptive_pricing` off on the REAL client's payment page — the
// suite runs the fake client, which never builds Stripe's request (recorded in OPEN.md, D-A4-ADAPTIVE-UNTESTED).

$t = 'tests/Feature/StripePaymentConfirmationTest.php';
$folio = 'app/Services/FolioService.php';
$concern = 'app/Http/Controllers/Concerns/HandlesStripeLifecycleEvents.php';
$amount = 'a "succeeded" for a DIFFERENT AMOUNT settles nothing';

return [
    ['id' => 'R2-CONF-M1', 'name' => 'A different amount settles anyway', 'file' => $folio,
        'old' => 'if ($statedMinor !== null && $statedMinor !== (int) $payment->amount_minor) {',
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => $amount]]],
    ['id' => 'R2-CONF-M2', 'name' => 'A different currency settles anyway', 'file' => $folio,
        'old' => 'return $statedCurrency !== null && strtoupper(trim($statedCurrency)) !== strtoupper((string) $payment->currency);',
        'new' => 'return false;',
        'tests' => [['file' => $t, 'filter' => 'DIFFERENT CURRENCY settles nothing']]],
    ['id' => 'R2-CONF-M3', 'name' => 'Stripe\'s lower-case currency is read as a different one', 'file' => $folio,
        'old' => 'return $statedCurrency !== null && strtoupper(trim($statedCurrency)) !== strtoupper((string) $payment->currency);',
        'new' => 'return $statedCurrency !== null && trim($statedCurrency) !== strtoupper((string) $payment->currency);',
        'tests' => [['file' => $t, 'filter' => 'DIFFERENT CURRENCY settles nothing']]],
    ['id' => 'R2-CONF-M4', 'name' => 'A failed payment is checked too, and stays pending', 'file' => $folio,
        'old' => "if (\$toStatus === 'succeeded' && self::confirmationDisagrees(\$locked, \$statedMinor, \$statedCurrency)) {",
        'new' => 'if (self::confirmationDisagrees($locked, $statedMinor, $statedCurrency)) {',
        'tests' => [['file' => $t, 'filter' => 'a FAILED payment is never checked']]],
    ['id' => 'R2-CONF-M5', 'name' => 'A repeated disagreement writes the trail again', 'file' => $folio,
        'old' => "                if (\$locked->confirmation_mismatch_at !== null) {\n                    return ['mismatch_again', \$locked];\n                }\n",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => $amount]]],
    ['id' => 'R2-CONF-M6', 'name' => 'The status is read from the caller\'s copy, outside the lock', 'file' => $folio,
        'old' => "            \$locked = Payment::query()->lockForUpdate()->findOrFail(\$payment->getKey());\n\n            if ((string) \$locked->status !== 'pending') {\n                return ['already', \$locked];",
        'new' => "            \$locked = Payment::query()->lockForUpdate()->findOrFail(\$payment->getKey());\n\n            if ((string) \$payment->status !== 'pending') {\n                return ['already', \$locked];",
        'tests' => [['file' => $t, 'filter' => 'the status is re-read inside the row lock']]],
    ['id' => 'R2-CONF-M7', 'name' => 'The mismatch leaves no audit row', 'file' => $folio,
        'old' => "                \$this->audit->record('payment.confirmation_mismatch', \$locked, ['status' => 'pending'], \$seen + ['status' => 'pending']);\n",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => $amount]]],
    ['id' => 'R2-CONF-M8', 'name' => 'The receivers pass no amount or currency', 'file' => $concern,
        // re-anchored 2026-12-08 (A6 put the call inside a closure that ties the intent first)
        'old' => "\$folios->settlePayment(\$payment, \$toStatus, \$event->livemode(), \$event->amountReceived(), \$event->objectField('currency'));",
        'new' => '$folios->settlePayment($payment, $toStatus, $event->livemode(), null, null);',
        'tests' => [['file' => $t, 'filter' => $amount]]],
    ['id' => 'R2-CONF-M9', 'name' => 'The Connect endpoint settles without the check', 'file' => 'app/Http/Controllers/StripeConnectWebhookController.php',
        'old' => 'fn (): JsonResponse => $this->settlePaymentFromEvent($event, $payment, $to, $folios),',
        'new' => 'fn (): JsonResponse => $this->once($event, fn () => $folios->settlePayment($payment, $to, $event->livemode())),',
        'tests' => [['file' => $t, 'filter' => 'the Connect endpoint applies the same check']]],
    ['id' => 'R2-CONF-M10', 'name' => 'A mismatch is answered 500 — Stripe retries it for days', 'file' => $concern,
        // re-anchored 2026-12-08: A6 added a second catch (the completed page — R2-PAGE-M17); this one is the intent events'
        'old' => "        } catch (PaymentConfirmationMismatchException) {\n            return response()->json(['status' => 'unresolved'], 202);\n        }\n    }\n\n    /**\n     * ⚠️ Release 2 · A6 — the pending card payment",
        'new' => "        } catch (\\LogicException) {\n            return response()->json(['status' => 'unresolved'], 202);\n        }\n    }\n\n    /**\n     * ⚠️ Release 2 · A6 — the pending card payment",
        'tests' => [['file' => $t, 'filter' => $amount]]],
    ['id' => 'R2-CONF-M11', 'name' => 'The unpaid sweep releases a booking Stripe confirmed for a different amount', 'file' => 'app/Support/Booking/UnpaidBookingRelease.php',
        'old' => "->where(fn (\$q) => \$q->where('status', 'succeeded')->orWhereNotNull('confirmation_mismatch_at'))",
        'new' => "->where('status', 'succeeded')",
        'tests' => [['file' => $t, 'filter' => 'the unpaid-booking sweep NEVER releases']]],
    ['id' => 'R2-CONF-M12', 'name' => 'The reconciliation does not list them', 'file' => 'app/Support/Reconciliation/BillingReconciler.php',
        'old' => "            \$this->paymentsConfirmedForADifferentAmount(),\n",
        'new' => '',
        'tests' => [['file' => $t, 'filter' => 'the reconciliation lists every payment']]],
    ['id' => 'R2-CONF-M13', 'name' => 'An event with only `amount` is not checked', 'file' => 'app/Payments/Stripe/StripeEvent.php',
        'old' => "return \$this->objectInt('amount_received') ?? \$this->objectInt('amount');",
        'new' => "return \$this->objectInt('amount_received');",
        'tests' => [['file' => $t, 'filter' => 'when the event states no']]],
];
