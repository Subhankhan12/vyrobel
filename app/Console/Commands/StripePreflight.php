<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Payout;
use App\Models\Plan;
use App\Payments\Stripe\StripeAccountSetup;
use App\Payments\Stripe\StripeAccountSetupResolver;
use App\Payments\Stripe\StripeErrorText;
use App\Payments\Stripe\StripeMode;
use App\Payments\Stripe\StripeSetupRefusedException;
use App\Payments\Stripe\StripeWebhookEvents;
use App\Support\Billing\StripePriceSpec;
use App\Support\Billing\StripePriceWiring;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Stripe\Util\ApiVersion;
use Throwable;

/**
 * ⚠️⚠️ RELEASE 2 · A10 — IS ONE STRIPE KEY SET READY? (his answer of 2026-12-08: "Server settings + one command").
 *
 * Checks the test or the live set — the one named, before the site is switched to it — and changes NOTHING, here or at Stripe:
 *   · the settings: each key there and of that mode, both webhook signing secrets there and not the same one;
 *   · the plans: every active plan names a Price of that mode;
 *   · Stripe itself, asked with that key (READ ONLY): the key answers; each plan's Price charges exactly what the plan shows
 *     ({@see StripePriceSpec} — the dashboard check docs/BILLING-STRIPE-PRICES.md left to a person); each of the two webhook
 *     endpoints exists once, is on and is sent every event its receiver acts on ({@see StripeWebhookEvents}); Connect answers;
 *   · live only: production, and F5 (OPEN.md) — a test-mode transfer to an owner that Stripe confirmed must already exist.
 *
 * Exit 0 only when nothing is wrong. ⚠️ It prints the NAMES of settings and Stripe's ids, never a key or a secret, and never
 * Stripe's error messages (they repeat part of the key) — {@see StripeErrorText}.
 */
class StripePreflight extends Command
{
    protected $signature = 'stripe:preflight
        {--mode= : test or live (default: the STRIPE_MODE setting)}';

    protected $description = 'Check one Stripe key set (test or live) before it is used: settings, plan prices, webhook endpoints, Connect — reads only.';

    private int $problems = 0;

    public function handle(StripeAccountSetupResolver $resolver, TenantContext $tenant): int
    {
        $this->problems = 0;   // the same command object can run twice in one process (Artisan::call) — each run counts its own

        $configured = StripeMode::configured();
        $mode = strtolower(trim((string) ($this->option('mode') ?? $configured ?? '')));
        if (! in_array($mode, [StripeMode::TEST, StripeMode::LIVE], true)) {
            $this->line('  ✗ --mode must be "test" or "live", and STRIPE_MODE is neither.');

            return self::FAILURE;
        }
        $set = strtoupper($mode);
        $environment = (string) app()->environment();

        $this->line('');
        $this->line("Stripe preflight — {$mode} mode (it reads only: nothing is created or changed; no key is printed)");

        // ── settings ────────────────────────────────────────────────────────────────────────────────
        $this->section('Settings');
        if ($configured === null) {
            $this->bad('STRIPE_MODE is neither "test" nor "live".');
        } else {
            $this->good("STRIPE_MODE is \"{$configured}\"".($configured === $mode ? '' : " — this checks the {$mode} set, which is not the active one"));
        }

        $refusals = StripeMode::setRefusals($mode, $environment);
        foreach ($refusals as $reason) {
            $this->bad($reason);
        }
        if ($refusals === []) {
            $this->good("STRIPE_{$set}_SECRET is a {$mode}-mode secret key.");
        }
        $publishable = trim((string) config("services.stripe.{$mode}.key"));
        if ($publishable === '') {
            $this->bad("There is no {$mode}-mode publishable key (STRIPE_{$set}_PUBLISHABLE).");
        } elseif (StripeMode::ofKey($publishable) === $mode && str_starts_with($publishable, 'pk_')) {
            $this->good("STRIPE_{$set}_PUBLISHABLE is a {$mode}-mode publishable key.");
        }

        $account = trim((string) config("services.stripe.{$mode}.webhook_secret"));
        $connect = trim((string) config("services.stripe.{$mode}.connect_webhook_secret"));
        foreach (["STRIPE_{$set}_WEBHOOK_SECRET" => $account, "STRIPE_{$set}_CONNECT_WEBHOOK_SECRET" => $connect] as $name => $value) {
            if ($value === '') {
                $this->bad("{$name} is not set.");
            } elseif (! str_starts_with($value, 'whsec_')) {
                $this->bad("{$name} is not a webhook signing secret (they start whsec_).");
            } else {
                $this->good("{$name} is set.");
            }
        }
        if ($account !== '' && $account === $connect) {
            $this->bad("STRIPE_{$set}_WEBHOOK_SECRET and STRIPE_{$set}_CONNECT_WEBHOOK_SECRET are the same — each endpoint has its own; one of them is wrong.");
        }

        $this->info_('the site speaks to Stripe now as: '.StripeMode::effective($environment)
            .((bool) config('services.stripe.fake', true) ? ' (STRIPE_FAKE is on — nothing reaches Stripe until it is switched off)' : ''));
        if ($mode === StripeMode::LIVE) {
            if ((bool) config('services.stripe.live_confirmed', false)) {
                $this->good('STRIPE_LIVE_CONFIRMED is set.');
            } elseif ($configured === StripeMode::LIVE) {
                $this->bad('STRIPE_MODE is live but STRIPE_LIVE_CONFIRMED is not set — the site refuses live mode.');
            } else {
                $this->info_('STRIPE_LIVE_CONFIRMED is not set yet — `ops/secrets.sh stripe-mode live` sets it, after this passes.');
            }
        }

        // ── the plans ───────────────────────────────────────────────────────────────────────────────
        $this->section('Plans (each active plan names a '.$mode.'-mode Price)');
        $plans = Plan::query()->where('is_active', true)->orderBy('code')->get();
        $priced = [];
        foreach ($plans as $plan) {
            $priceId = (string) ($plan->stripePriceIdForMode($mode) ?? '');
            if ($priceId === '') {
                $this->bad("{$plan->code}: no {$mode}-mode Price id (`stripe:setup --mode={$mode}` creates one)");
            } elseif (str_starts_with($priceId, StripePriceWiring::FAKE_PREFIX) || ! str_starts_with($priceId, 'price_')) {
                $this->bad("{$plan->code}: names {$priceId}, which is not a Stripe Price (`stripe:setup --mode={$mode}` creates one)");
            } else {
                $priced[] = [$plan, $priceId];
            }
        }
        if ($plans->isEmpty()) {
            $this->bad('there is no active plan to sell.');
        }

        // ── Stripe itself, read only ────────────────────────────────────────────────────────────────
        $this->section("Stripe, asked with the {$mode}-mode key (read only)");
        try {
            $stripe = $resolver->for($mode);
        } catch (StripeSetupRefusedException $e) {
            $this->bad('not asked: '.$e->getMessage());
            $stripe = null;
        }
        if ($stripe !== null) {
            $this->askStripe($stripe, $priced, $mode);
        }

        // ── live: F5 ────────────────────────────────────────────────────────────────────────────────
        if ($mode === StripeMode::LIVE) {
            $this->section('F5 (OPEN.md) — before any live key');
            $proven = $tenant->runAsSuperAdmin(fn (): int => Payout::query()
                ->where('rail', 'stripe_connect')->where('status', 'paid')->where('livemode', false)
                ->where('external_ref', 'like', 'tr\_%')->where('external_ref', 'not like', 'tr\_fake\_%')->count());
            if ($proven > 0) {
                $this->good("{$proven} test-mode transfer(s) to an owner that Stripe confirmed (payout confirmation proven).");
            } else {
                $this->bad('no test-mode transfer to an owner that Stripe confirmed yet — F5 asks for one before any live key.');
            }
            $this->info_('ADMIN 06 is live; B20 is his to settle (OPEN.md F5) — this command cannot see it.');
        }

        $this->line('');
        if ($this->problems > 0) {
            $this->line("  ✗ {$this->problems} problem(s) — the {$mode} set is NOT ready.");

            return self::FAILURE;
        }
        $this->line("  ✓ the {$mode} set is ready.");

        return self::SUCCESS;
    }

    /** @param list<array{0: Plan, 1: string}> $priced */
    private function askStripe(StripeAccountSetup $stripe, array $priced, string $mode): void
    {
        try {
            $account = $stripe->account();
            $this->good("the key answers (account {$account['id']}".($account['charges_enabled'] ? '' : ' — ⚠️ Stripe says it cannot take charges yet').')');
        } catch (Throwable $e) {
            $this->bad('the key does not answer ('.StripeErrorText::of($e).') — nothing else was asked.');

            return;
        }

        foreach ($priced as [$plan, $priceId]) {
            try {
                $price = $stripe->price($priceId);
            } catch (Throwable $e) {
                $this->bad("{$plan->code} → {$priceId}: could not be read (".StripeErrorText::of($e).')');

                continue;
            }
            if ($price === null) {
                $this->bad("{$plan->code} → {$priceId}: Stripe has no such Price in {$mode} mode");

                continue;
            }
            $problems = StripePriceSpec::problems($plan, $price, $mode);
            if ($problems === []) {
                $spec = StripePriceSpec::for($plan);
                $this->good(sprintf('%s → %s: %s %s every %s, tax %s', $plan->code, $priceId, strtoupper($spec['currency']),
                    number_format($spec['unit_amount'] / 100, 2, '.', ''), $spec['interval'], $spec['tax_behavior']));
            } else {
                $this->bad("{$plan->code} → {$priceId}: ".implode('; ', $problems));
            }
        }

        try {
            $endpoints = $stripe->webhookEndpoints();
        } catch (Throwable $e) {
            $this->bad('the webhook endpoints could not be read ('.StripeErrorText::of($e).')');
            $endpoints = null;
        }
        if ($endpoints !== null) {
            foreach (StripeWebhookEvents::endpoints() as $want) {
                $this->checkEndpoint($endpoints, $want);
            }
            $this->info_('whether the …/connect endpoint listens to CONNECTED accounts cannot be read back from Stripe — stripe:setup creates it that way; the Dashboard shows it under "Connected accounts".');
        }

        try {
            $stripe->connectedAccountsListed();
            $this->good('Connect answers (Stripe lists connected accounts for this platform).');
        } catch (Throwable $e) {
            $this->bad('Connect does not answer ('.StripeErrorText::of($e).') — card pages and owner payouts need it.');
        }
    }

    /**
     * @param  list<array{id: string, url: string, status: string, enabled_events: list<string>, api_version: ?string}>  $endpoints
     * @param  array{url: string, events: list<string>, connect: bool}  $want
     */
    private function checkEndpoint(array $endpoints, array $want): void
    {
        $found = array_values(array_filter($endpoints, fn (array $e): bool => rtrim($e['url'], '/') === rtrim($want['url'], '/')));
        if ($found === []) {
            $this->bad("{$want['url']}: no webhook endpoint (`stripe:setup` creates it).");

            return;
        }
        if (count($found) > 1) {
            $this->bad("{$want['url']}: ".count($found).' endpoints — each signs with its own secret, so all but one fail every delivery. Delete the extra in the Dashboard.');

            return;
        }
        $endpoint = $found[0];
        $missing = in_array('*', $endpoint['enabled_events'], true) ? [] : array_values(array_diff($want['events'], $endpoint['enabled_events']));
        if ($endpoint['status'] !== 'enabled') {
            $this->bad("{$want['url']} ({$endpoint['id']}): Stripe has switched it off ({$endpoint['status']}) — `stripe:setup` switches it back on.");
        } elseif ($missing !== []) {
            $this->bad("{$want['url']} ({$endpoint['id']}): not sent ".count($missing).' event type(s) its receiver acts on: '.implode(', ', $missing).' (`stripe:setup` adds them).');
        } else {
            $this->good("{$want['url']} ({$endpoint['id']}): on, sent every event type its receiver acts on.");
        }
        if ($endpoint['api_version'] !== null && $endpoint['api_version'] !== ApiVersion::CURRENT) {
            $this->info_("{$endpoint['id']} sends events in API version {$endpoint['api_version']}; this code is built on ".ApiVersion::CURRENT.'.');
        }
    }

    private function section(string $title): void
    {
        $this->line('');
        $this->line($title);
    }

    private function good(string $text): void
    {
        $this->line('  ✓ '.$text);
    }

    private function bad(string $text): void
    {
        $this->problems++;
        $this->line('  ✗ '.$text);
    }

    private function info_(string $text): void
    {
        $this->line('  · '.$text);
    }
}
