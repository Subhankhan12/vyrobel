<?php

declare(strict_types=1);

namespace App\Payments\Stripe;

use Stripe\Exception\InvalidRequestException;
use Stripe\Price;
use Stripe\StripeClient as StripeSdk;
use Stripe\Util\ApiVersion;

/**
 * Release 2 · A10 — {@see StripeAccountSetup} on the Stripe SDK, with one mode's key. Products, prices, webhook endpoints and a
 * read of the account; nothing that charges, refunds or transfers. ⚠️ A created endpoint's `secret` is in Stripe's answer and is
 * dropped here, on purpose (hard rule 1): he reveals it in the Dashboard and types it.
 */
final class RealStripeAccountSetup implements StripeAccountSetup
{
    public function __construct(private readonly StripeSdk $stripe) {}

    public function account(): array
    {
        $account = $this->stripe->accounts->retrieve();

        return ['id' => (string) $account->id, 'charges_enabled' => (bool) ($account->charges_enabled ?? false)];
    }

    public function price(string $id): ?array
    {
        try {
            return self::priceShape($this->stripe->prices->retrieve($id));
        } catch (InvalidRequestException $e) {
            if ($e->getHttpStatus() === 404) {
                return null;
            }
            throw $e;
        }
    }

    public function priceByLookupKey(string $lookupKey): ?array
    {
        $found = $this->stripe->prices->all(['lookup_keys' => [$lookupKey], 'limit' => 1]);
        $price = $found->data[0] ?? null;

        return $price instanceof Price ? self::priceShape($price) : null;
    }

    public function productExists(string $id): bool
    {
        try {
            $this->stripe->products->retrieve($id);

            return true;
        } catch (InvalidRequestException $e) {
            if ($e->getHttpStatus() === 404) {
                return false;
            }
            throw $e;
        }
    }

    public function createProduct(string $id, string $name): void
    {
        $this->stripe->products->create(['id' => $id, 'name' => $name, 'metadata' => ['created_by' => 'stripe:setup']]);
    }

    public function createPrice(array $spec, string $planCode): array
    {
        return self::priceShape($this->stripe->prices->create([
            'product' => $spec['product_id'],
            'currency' => $spec['currency'],
            'unit_amount' => $spec['unit_amount'],
            'recurring' => ['interval' => $spec['interval'], 'interval_count' => 1, 'usage_type' => 'licensed'],
            'tax_behavior' => $spec['tax_behavior'],
            'lookup_key' => $spec['lookup_key'],
            'metadata' => ['vyrobel_plan' => $planCode, 'created_by' => 'stripe:setup'],
        ]));
    }

    public function webhookEndpoints(): array
    {
        $endpoints = [];
        foreach ($this->stripe->webhookEndpoints->all(['limit' => 100])->autoPagingIterator() as $endpoint) {
            $endpoints[] = [
                'id' => (string) $endpoint->id,
                'url' => (string) $endpoint->url,
                'status' => (string) $endpoint->status,
                'enabled_events' => array_values(array_map('strval', (array) $endpoint->enabled_events)),
                'api_version' => $endpoint->api_version === null ? null : (string) $endpoint->api_version,
            ];
        }

        return $endpoints;
    }

    public function createWebhookEndpoint(string $url, array $events, bool $connect): string
    {
        $endpoint = $this->stripe->webhookEndpoints->create([
            'url' => $url,
            'enabled_events' => $events,
            'connect' => $connect,
            'api_version' => ApiVersion::CURRENT,
            'description' => $connect ? 'Vyrobel — connected accounts (stripe:setup)' : 'Vyrobel — platform account (stripe:setup)',
        ]);

        return (string) $endpoint->id;   // ⚠️ $endpoint->secret is deliberately dropped
    }

    public function updateWebhookEndpoint(string $id, array $events): void
    {
        $this->stripe->webhookEndpoints->update($id, ['enabled_events' => $events, 'disabled' => false]);
    }

    public function connectedAccountsListed(): int
    {
        return count($this->stripe->accounts->all(['limit' => 1])->data);
    }

    /** @return array{id: string, active: bool, livemode: bool, currency: ?string, unit_amount: ?int, interval: ?string, interval_count: ?int, usage_type: ?string, billing_scheme: ?string, tax_behavior: ?string, lookup_key: ?string, product: ?string} */
    private static function priceShape(Price $price): array
    {
        $recurring = $price->recurring;
        $product = $price->product;

        return [
            'id' => (string) $price->id,
            'active' => (bool) $price->active,
            'livemode' => (bool) $price->livemode,
            'currency' => strtolower((string) $price->currency),
            'unit_amount' => $price->unit_amount === null ? null : (int) $price->unit_amount,
            'interval' => $recurring?->interval === null ? null : (string) $recurring->interval,
            'interval_count' => $recurring?->interval_count === null ? null : (int) $recurring->interval_count,
            'usage_type' => $recurring?->usage_type === null ? null : (string) $recurring->usage_type,
            'billing_scheme' => (string) $price->billing_scheme,
            'tax_behavior' => $price->tax_behavior === null ? null : (string) $price->tax_behavior,
            'lookup_key' => $price->lookup_key === null ? null : (string) $price->lookup_key,
            'product' => is_string($product) ? $product : (string) $product->id,
        ];
    }
}
