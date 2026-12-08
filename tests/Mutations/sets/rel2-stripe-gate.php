<?php

declare(strict_types=1);

// Release 2 · A3 (2026-12-08): every verified Stripe event passes StripeWebhookGate before any handler — the other Stripe mode,
// a connected account's event at the account endpoint and an unknown account at the Connect endpoint are recorded `failed` and
// never acted on; a completed page that sold no subscription never reaches billing. The tests are in StripeWebhookGateTest.

$t = 'tests/Feature/StripeWebhookGateTest.php';
$gate = 'app/Payments/Stripe/StripeWebhookGate.php';

return [
    ['id' => 'R2-GATE-M1', 'name' => 'An event of the other Stripe mode is acted on', 'file' => $gate,
        'old' => 'if ($live !== null && $live !== ($mode === StripeMode::LIVE)) {',
        'new' => 'if (false) {',
        'tests' => [['file' => $t, 'filter' => 'refuses an event of the other Stripe mode']]],
    ['id' => 'R2-GATE-M2', 'name' => 'Every event is acted on while STRIPE_MODE is unknown', 'file' => $gate,
        'old' => "            return 'STRIPE_MODE is neither \"test\" nor \"live\", so no Stripe event is acted on';",
        'new' => '            $mode = StripeMode::TEST;',
        'tests' => [['file' => $t, 'filter' => 'acts on no Stripe event at all while STRIPE_MODE is unknown']]],
    ['id' => 'R2-GATE-M3', 'name' => 'A connected account\'s event is acted on at the account endpoint', 'file' => $gate,
        'old' => "            return \$account === null\n                ? null\n                : 'an event about a connected account reached the account endpoint",
        'new' => "            return true\n                ? null\n                : 'an event about a connected account reached the account endpoint",
        'tests' => [['file' => $t, 'filter' => 'refuses a connected account\'s event at the account endpoint']]],
    ['id' => 'R2-GATE-M4', 'name' => 'An unknown connected account\'s event is acted on at the Connect endpoint', 'file' => $gate,
        'old' => "return \$known ? null : 'an event about a connected account this deployment does not know';",
        'new' => 'return null;',
        'tests' => [['file' => $t, 'filter' => 'refuses an account this deployment does not know']]],
    ['id' => 'R2-GATE-M5', 'name' => 'A known connected account is refused at the Connect endpoint too', 'file' => $gate,
        'old' => "return \$known ? null : 'an event about a connected account this deployment does not know';",
        'new' => "return 'an event about a connected account this deployment does not know';",
        'tests' => [['file' => $t, 'filter' => 'lets a known one through']]],
    ['id' => 'R2-GATE-M6', 'name' => 'The account endpoint skips the gate', 'file' => 'app/Http/Controllers/StripeWebhookController.php',
        'old' => 'if (($refused = $this->refusedByGate($event, $tenant, connectEndpoint: false)) !== null) {',
        'new' => 'if (($refused = null) !== null) {',
        'tests' => [['file' => $t, 'filter' => 'refuses an event of the other Stripe mode']]],
    ['id' => 'R2-GATE-M7', 'name' => 'The Connect endpoint skips the gate', 'file' => 'app/Http/Controllers/StripeConnectWebhookController.php',
        'old' => 'if (($refused = $this->refusedByGate($event, $tenant, connectEndpoint: true)) !== null) {',
        'new' => 'if (($refused = null) !== null) {',
        'tests' => [['file' => $t, 'filter' => 'refuses an account this deployment does not know']]],
    ['id' => 'R2-GATE-M8', 'name' => 'A refusal is recorded as ignored — off the reconciliation\'s list', 'file' => 'app/Http/Controllers/Concerns/HandlesStripeLifecycleEvents.php',
        'old' => "            reason: \$reason,\n            status: WebhookEvent::STATUS_FAILED,\n        ));\n\n        return response()->json(['status' => 'unresolved'], 202);\n    }\n\n    /**\n     * Settle a pending card payment",
        'new' => "            reason: \$reason,\n            status: WebhookEvent::STATUS_IGNORED,\n        ));\n\n        return response()->json(['status' => 'unresolved'], 202);\n    }\n\n    /**\n     * Settle a pending card payment",
        'tests' => [['file' => $t, 'filter' => 'refuses an event of the other Stripe mode']]],
    ['id' => 'R2-GATE-M9', 'name' => 'A guest\'s completed card page activates the operator\'s subscription', 'file' => 'app/Http/Controllers/StripeWebhookController.php',
        'old' => "            || (\$event->type === 'checkout.session.completed' && (\$event->objectField('mode') ?? 'subscription') !== 'subscription')) {",
        'new' => '            ) {',
        'tests' => [['file' => $t, 'filter' => 'never activates billing on a completed page that sold no subscription']]],
];
