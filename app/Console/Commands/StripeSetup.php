<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Plan;
use App\Payments\Stripe\StripeAccountSetup;
use App\Payments\Stripe\StripeAccountSetupResolver;
use App\Payments\Stripe\StripeErrorText;
use App\Payments\Stripe\StripeMode;
use App\Payments\Stripe\StripeSetupRefusedException;
use App\Payments\Stripe\StripeWebhookEvents;
use App\Support\Billing\StripePriceSpec;
use App\Support\Platform\PlatformAuditLogger;
use Illuminate\Console\Command;
use Throwable;

/**
 * ⚠️⚠️ RELEASE 2 · A10 — MAKE WHAT THE SITE NEEDS IN HIS STRIPE ACCOUNT, in one mode (his answer of 2026-12-08: "Server settings +
 * one command"). HE runs it — `ops/secrets.sh stripe-test | stripe-live` runs it for him once his keys are in.
 *
 *   · for each active plan, a Price that charges exactly what the plan shows ({@see StripePriceSpec}) — an existing one with the
 *     same terms is reused (found by its lookup key), never a second one; the plan is set to name it (`stripe_price_id` in test
 *     mode, `stripe_price_id_live` in live mode) and the change is written to the platform audit;
 *   · the two webhook endpoints, each subscribed to every event its receiver acts on ({@see StripeWebhookEvents}) — an existing
 *     one is completed and switched back on, never duplicated.
 *
 * ⚠️ IT NEVER CHARGES, REFUNDS OR MOVES MONEY: products, prices and endpoints only. ⚠️ An endpoint's signing secret is NEVER
 *    printed (Stripe returns it once; it is dropped): he reveals it in the Dashboard and types it (hard rule 1). ⚠️ Live mode:
 *    production only, and only when he types LIVE at the prompt — a session, with no terminal, cannot answer it.
 * Exit 0 only when every part was done. Running it again changes nothing that is already right.
 */
class StripeSetup extends Command
{
    protected $signature = 'stripe:setup
        {--mode=test : test or live}';

    protected $description = 'Create the plan prices and the two webhook endpoints in your Stripe account (one mode); never charges or moves money.';

    private int $problems = 0;

    public function handle(StripeAccountSetupResolver $resolver, PlatformAuditLogger $audit): int
    {
        $this->problems = 0;   // the same command object can run twice in one process (Artisan::call) — each run counts its own

        $mode = strtolower(trim((string) $this->option('mode')));
        if (! in_array($mode, [StripeMode::TEST, StripeMode::LIVE], true)) {
            $this->line('  ✗ --mode must be "test" or "live" — nothing was done.');

            return self::FAILURE;
        }

        try {
            $stripe = $resolver->for($mode);
        } catch (StripeSetupRefusedException $e) {
            $this->line('  ✗ '.$e->getMessage().' — nothing was done.');

            return self::FAILURE;
        }

        if ($mode === StripeMode::LIVE) {
            $typed = $this->ask('This creates products, prices and webhook endpoints in your LIVE Stripe account (it charges nobody). Type LIVE to go on');
            if ($typed !== 'LIVE') {
                $this->line('  ✗ not confirmed — nothing was done.');

                return self::FAILURE;
            }
        }

        $this->line('');
        $this->line("Stripe setup — {$mode} mode (products, prices, webhook endpoints; it never charges or moves money; no secret is printed)");

        try {
            $account = $stripe->account();
            $this->line("  · account {$account['id']}");
        } catch (Throwable $e) {
            $this->line('  ✗ the key does not answer ('.StripeErrorText::of($e).') — nothing was done.');

            return self::FAILURE;
        }

        $this->line('');
        $this->line('Prices');
        foreach (Plan::query()->where('is_active', true)->orderBy('code')->get() as $plan) {
            $this->wirePlan($stripe, $plan, $mode, $audit);
        }

        $this->line('');
        $this->line('Webhook endpoints');
        $this->ensureEndpoints($stripe, $mode);

        $this->line('');
        if ($this->problems > 0) {
            $this->line("  ✗ {$this->problems} part(s) not done — read the ✗ lines above. Nothing was charged.");

            return self::FAILURE;
        }
        $this->line("  ✓ done. Next: `php artisan stripe:preflight --mode={$mode}`.");

        return self::SUCCESS;
    }

    private function wirePlan(StripeAccountSetup $stripe, Plan $plan, string $mode, PlatformAuditLogger $audit): void
    {
        $spec = StripePriceSpec::for($plan);
        if ($spec['unit_amount'] <= 0) {
            $this->bad("{$plan->code}: the plan has no price to charge — not created");

            return;
        }

        try {
            $price = $stripe->priceByLookupKey($spec['lookup_key']);
            $made = false;
            // an existing price with these terms is reused only when it really charges them, in this mode
            if ($price !== null && StripePriceSpec::problems($plan, $price, $mode) !== []) {
                $this->bad("{$plan->code}: Stripe already has {$price['id']} under this plan's key, but it does not charge what the plan shows — archive it in the Dashboard, then run this again");

                return;
            }
            if ($price === null) {
                if (! $stripe->productExists($spec['product_id'])) {
                    $stripe->createProduct($spec['product_id'], $spec['product_name']);
                }
                $price = $stripe->createPrice($spec, (string) $plan->code);
                $made = true;
            }
        } catch (Throwable $e) {
            $this->bad("{$plan->code}: Stripe refused (".StripeErrorText::of($e).')');

            return;
        }

        $column = Plan::priceColumnFor($mode);
        $was = $plan->{$column};
        if ($was !== $price['id']) {
            $plan->forceFill([$column => $price['id']])->save();
            $audit->record('platform.plan.stripe_price_wired', [
                'plan' => $plan->code, 'mode' => $mode, 'from' => $was, 'to' => $price['id'], 'by' => 'stripe:setup',
            ], 'plan', (string) $plan->getKey(), reason: 'stripe:setup --mode='.$mode);
        }

        $this->good(sprintf('%s → %s (%s; %s %s every %s, tax %s)%s', $plan->code, $price['id'], $made ? 'created' : 'already there',
            strtoupper($spec['currency']), number_format($spec['unit_amount'] / 100, 2, '.', ''), $spec['interval'], $spec['tax_behavior'],
            $was !== $price['id'] ? ' — the plan now names it' : ''));
    }

    private function ensureEndpoints(StripeAccountSetup $stripe, string $mode): void
    {
        $base = (string) config('app.url');
        $host = (string) parse_url($base, PHP_URL_HOST);
        if (parse_url($base, PHP_URL_SCHEME) !== 'https' || $host === '' || $host === 'localhost' || str_ends_with($host, '.test')
            || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $this->bad("webhook endpoints need the site's public https address, and APP_URL is not one — not created");

            return;
        }

        try {
            $existing = $stripe->webhookEndpoints();
        } catch (Throwable $e) {
            $this->bad('the webhook endpoints could not be read ('.StripeErrorText::of($e).')');

            return;
        }

        $set = strtoupper($mode);
        foreach (StripeWebhookEvents::endpoints() as $kind => $want) {
            $secretName = $kind === 'connect' ? "STRIPE_{$set}_CONNECT_WEBHOOK_SECRET" : "STRIPE_{$set}_WEBHOOK_SECRET";
            $found = array_values(array_filter($existing, fn (array $e): bool => rtrim($e['url'], '/') === rtrim($want['url'], '/')));
            try {
                if (count($found) > 1) {
                    $this->bad("{$want['url']}: ".count($found).' endpoints already — delete all but one in the Dashboard, then run this again');

                    continue;
                }
                if ($found === []) {
                    $id = $stripe->createWebhookEndpoint($want['url'], $want['events'], $want['connect']);
                    $this->good("{$want['url']} → {$id} (created). Its signing secret: Dashboard → Developers → Webhooks → this endpoint → Reveal — {$secretName}.");

                    continue;
                }

                $endpoint = $found[0];
                $missing = in_array('*', $endpoint['enabled_events'], true) ? [] : array_values(array_diff($want['events'], $endpoint['enabled_events']));
                if ($missing !== [] || $endpoint['status'] !== 'enabled') {
                    $events = in_array('*', $endpoint['enabled_events'], true)
                        ? ['*'] : array_values(array_unique([...$endpoint['enabled_events'], ...$want['events']]));
                    $stripe->updateWebhookEndpoint($endpoint['id'], $events);
                    $this->good("{$want['url']} → {$endpoint['id']} (already there; ".($missing !== [] ? count($missing).' event type(s) added' : '').($missing !== [] && $endpoint['status'] !== 'enabled' ? ', ' : '').($endpoint['status'] !== 'enabled' ? 'switched back on' : '').'). Its secret is unchanged — '.$secretName.'.');
                } else {
                    $this->good("{$want['url']} → {$endpoint['id']} (already there, nothing to change) — {$secretName}.");
                }
            } catch (Throwable $e) {
                $this->bad("{$want['url']}: Stripe refused (".StripeErrorText::of($e).')');
            }
        }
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
}
