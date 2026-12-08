<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

/**
 * Release 2 · A10 — what `stripe:preflight` reads and `stripe:setup` makes in HIS Stripe account, with ONE mode's key (test or
 * live — the set named, not necessarily the active one). Products, prices and webhook endpoints only: nothing here charges,
 * refunds or transfers, and nothing here can.
 *
 * Got through {@see StripeAccountSetupResolver::for()}, which refuses a set that is missing, of the other mode, or live outside
 * production. ⚠️ A webhook endpoint's signing secret, which Stripe returns once at creation, is never returned from here: he
 * reveals it in the Dashboard and types it himself (`ops/secrets.sh stripe-test | stripe-live`, hard rule 1).
 *
 * A price is read as: id, active, livemode, currency, unit_amount, interval, interval_count, usage_type, billing_scheme,
 * tax_behavior, lookup_key, product. An endpoint as: id, url, status, enabled_events, api_version.
 *
 * @phpstan-type StripePriceShape array{id: string, active: bool, livemode: bool, currency: ?string, unit_amount: ?int, interval: ?string, interval_count: ?int, usage_type: ?string, billing_scheme: ?string, tax_behavior: ?string, lookup_key: ?string, product: ?string}
 * @phpstan-type StripeEndpointShape array{id: string, url: string, status: string, enabled_events: list<string>, api_version: ?string}
 */
interface StripeAccountSetup
{
    /** @return array{id: string, charges_enabled: bool} the account the key belongs to */
    public function account(): array;

    /** @return StripePriceShape|null null when Stripe has no such price */
    public function price(string $id): ?array;

    /** @return StripePriceShape|null */
    public function priceByLookupKey(string $lookupKey): ?array;

    /** Whether the product exists (archived or not). */
    public function productExists(string $id): bool;

    public function createProduct(string $id, string $name): void;

    /**
     * @param  array{product_id: string, unit_amount: int, currency: string, interval: string, tax_behavior: string, lookup_key: string}  $spec
     * @return StripePriceShape
     */
    public function createPrice(array $spec, string $planCode): array;

    /** @return list<StripeEndpointShape> */
    public function webhookEndpoints(): array;

    /**
     * Create an endpoint, in the API version this code is built on. Returns its id only — never its signing secret.
     *
     * @param  list<string>  $events
     */
    public function createWebhookEndpoint(string $url, array $events, bool $connect): string;

    /**
     * Subscribe an existing endpoint to these events, and switch it back on if Stripe switched it off.
     *
     * @param  list<string>  $events
     */
    public function updateWebhookEndpoint(string $id, array $events): void;

    /** How many connected accounts a list of one returns — it throws when Stripe refuses to list them (Connect not on). */
    public function connectedAccountsListed(): int;
}
