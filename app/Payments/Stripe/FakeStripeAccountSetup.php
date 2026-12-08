<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use Illuminate\Support\Str;
use RuntimeException;
use Stripe\Util\ApiVersion;

/**
 * Release 2 · A10 — an in-memory Stripe account for `stripe:preflight` / `stripe:setup` tests: no network. It is its own resolver
 * and applies the SAME refusals as the real one ({@see StripeMode::setRefusals()}), so a refused key set is testable. Bound only by
 * a test (`app()->instance(StripeAccountSetupResolver::class, $fake)`), never by the container.
 */
final class FakeStripeAccountSetup implements StripeAccountSetup, StripeAccountSetupResolver
{
    /** The mode the last `for()` was asked for — what a created object's `livemode` says. */
    public ?string $mode = null;

    /** @var array<string, array{id: string, active: bool, livemode: bool, currency: ?string, unit_amount: ?int, interval: ?string, interval_count: ?int, usage_type: ?string, billing_scheme: ?string, tax_behavior: ?string, lookup_key: ?string, product: ?string}> */
    public array $prices = [];

    /** @var array<string, string> id => name */
    public array $products = [];

    /** @var array<string, array{id: string, url: string, status: string, enabled_events: list<string>, api_version: ?string, connect: bool, secret: string}> */
    public array $endpoints = [];

    /** When set, every call fails as Stripe would (a revoked key, a network failure). */
    public ?\Throwable $failWith = null;

    /** When set, listing connected accounts fails (the platform has not turned Connect on). */
    public ?RuntimeException $connectFailsWith = null;

    public int $connectedAccounts = 0;

    /** @var list<string> every call, in order — what a test reads to prove nothing was created */
    public array $calls = [];

    public function for(string $mode): StripeAccountSetup
    {
        $refusals = StripeMode::setRefusals($mode, (string) app()->environment());
        if ($refusals !== []) {
            throw new StripeSetupRefusedException(implode(' ', $refusals));
        }
        $this->mode = $mode;

        return $this;
    }

    public function account(): array
    {
        $this->call('account');

        return ['id' => 'acct_fake_platform', 'charges_enabled' => true];
    }

    public function price(string $id): ?array
    {
        $this->call('price');

        return $this->prices[$id] ?? null;
    }

    public function priceByLookupKey(string $lookupKey): ?array
    {
        $this->call('priceByLookupKey');
        foreach ($this->prices as $price) {
            if ($price['lookup_key'] === $lookupKey && $price['active']) {
                return $price;
            }
        }

        return null;
    }

    public function productExists(string $id): bool
    {
        $this->call('productExists');

        return isset($this->products[$id]);
    }

    public function createProduct(string $id, string $name): void
    {
        $this->call('createProduct');
        $this->products[$id] = $name;
    }

    public function createPrice(array $spec, string $planCode): array
    {
        $this->call('createPrice');
        if (! isset($this->products[$spec['product_id']])) {
            throw new RuntimeException('No such product: '.$spec['product_id']);
        }
        $id = 'price_'.Str::lower(Str::random(16));

        return $this->prices[$id] = $this->makePrice($id, $spec);
    }

    public function webhookEndpoints(): array
    {
        $this->call('webhookEndpoints');

        return array_values(array_map(fn (array $e): array => [
            'id' => $e['id'], 'url' => $e['url'], 'status' => $e['status'], 'enabled_events' => $e['enabled_events'], 'api_version' => $e['api_version'],
        ], $this->endpoints));
    }

    public function createWebhookEndpoint(string $url, array $events, bool $connect): string
    {
        $this->call('createWebhookEndpoint');
        $id = 'we_'.Str::lower(Str::random(16));
        // a real endpoint's secret comes back once, at creation — kept here only so a test can prove it is never printed
        $this->endpoints[$id] = ['id' => $id, 'url' => $url, 'status' => 'enabled', 'enabled_events' => $events,
            'api_version' => ApiVersion::CURRENT, 'connect' => $connect, 'secret' => 'whsec_'.Str::random(24)];

        return $id;
    }

    public function updateWebhookEndpoint(string $id, array $events): void
    {
        $this->call('updateWebhookEndpoint');
        $this->endpoints[$id]['enabled_events'] = $events;
        $this->endpoints[$id]['status'] = 'enabled';
    }

    public function connectedAccountsListed(): int
    {
        $this->call('connectedAccountsListed');
        if ($this->connectFailsWith !== null) {
            throw $this->connectFailsWith;
        }

        return min(1, $this->connectedAccounts);
    }

    /**
     * A price as a test sets it up — the shape a plan expects unless overridden.
     *
     * @param  array{product_id?: string, unit_amount?: int, currency?: string, interval?: string, tax_behavior?: string, lookup_key?: string}  $spec
     * @param  array<string, mixed>  $override
     */
    public function addPrice(string $id, array $spec, array $override = []): void
    {
        $this->prices[$id] = array_replace($this->makePrice($id, $spec), $override);
    }

    /** An endpoint as it might already exist in his account. */
    public function addEndpoint(string $url, array $events, string $status = 'enabled', ?string $apiVersion = null): string
    {
        $id = 'we_'.Str::lower(Str::random(16));
        $this->endpoints[$id] = ['id' => $id, 'url' => $url, 'status' => $status, 'enabled_events' => array_values($events),
            'api_version' => $apiVersion ?? ApiVersion::CURRENT, 'connect' => false, 'secret' => 'whsec_'.Str::random(24)];

        return $id;
    }

    private function call(string $name): void
    {
        $this->calls[] = $name;
        if ($this->failWith !== null) {
            throw $this->failWith;
        }
    }

    /**
     * @param  array{product_id?: string, unit_amount?: int, currency?: string, interval?: string, tax_behavior?: string, lookup_key?: string}  $spec
     * @return array{id: string, active: bool, livemode: bool, currency: ?string, unit_amount: ?int, interval: ?string, interval_count: ?int, usage_type: ?string, billing_scheme: ?string, tax_behavior: ?string, lookup_key: ?string, product: ?string}
     */
    private function makePrice(string $id, array $spec): array
    {
        return [
            'id' => $id, 'active' => true, 'livemode' => $this->mode === StripeMode::LIVE,
            'currency' => $spec['currency'] ?? 'eur', 'unit_amount' => $spec['unit_amount'] ?? 0,
            'interval' => $spec['interval'] ?? 'month', 'interval_count' => 1, 'usage_type' => 'licensed', 'billing_scheme' => 'per_unit',
            'tax_behavior' => $spec['tax_behavior'] ?? 'inclusive', 'lookup_key' => $spec['lookup_key'] ?? null, 'product' => $spec['product_id'] ?? null,
        ];
    }
}
