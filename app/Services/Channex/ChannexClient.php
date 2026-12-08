<?php

declare(strict_types=1);

namespace App\Services\Channex;

use App\Models\Channel;
use App\Models\Property;
use App\Support\Channex\ChannexConfig;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The REAL Channex client — Release 2 · C, written against Channex's published API (docs.channex.io, read 2026-12-09):
 *
 *   auth          header `user-api-key: <key>`; base https://staging.channex.io/api/v1 or https://app.channex.io/api/v1 (nothing else)
 *   setup         POST /properties {"property":…}, POST /room_types {"room_type":…}, POST /rate_plans {"rate_plan":…},
 *                 POST /webhooks {"webhook":…} — each answers 201 with the new id at data.id
 *   ARI           POST /availability {"values":[{property_id, room_type_id, date, availability}]}
 *                 POST /restrictions {"values":[{property_id, rate_plan_id, date, rate, min_stay_arrival, max_stay,
 *                 closed_to_arrival, closed_to_departure, stop_sell}]} — 200 with tasks; refused values come back as meta.warnings
 *   bookings      GET /booking_revisions/{id}, GET /booking_revisions/feed?filter[property_id]=…, POST /booking_revisions/{id}/ack
 *   OTAs          GET /channels?filter[property_id]=…, POST /channels/{id}/activate|deactivate
 *   channel setup POST /auth/one_time_token {"one_time_token":{property_id, username}} → data.token
 *
 * ⚠️ VERIFIED AGAINST THE DOCUMENTATION, NOT YET AGAINST A LIVE ACCOUNT (Reported, not Verified). The first staging run is the
 * checkpoint: `php artisan channex:check`, then connecting one test property. Known unknowns, handled on the safe side:
 *   · whether `date_to` is inclusive is not stated → every ARI value carries a single `date` (correct either way; larger payloads);
 *   · whether a channel list item nests its fields under `attributes` is not stated → both shapes are read.
 *
 * Refuses to send anything unless {@see ChannexConfig::ready()} — no key, or a base URL that is not one of Channex's two hosts.
 */
class ChannexClient implements ChannelManagerClient
{
    public function pushAri(Channel $channel, AriSnapshot $snapshot): void
    {
        $this->pushAriMany($channel, [$snapshot]);
    }

    public function pushAriMany(Channel $channel, array $snapshots): array
    {
        $today = $this->today($channel);
        $availability = [];
        $restrictions = [];

        foreach ($snapshots as $snapshot) {
            foreach ($snapshot->dates as $day) {
                if ($day->date < $today) {
                    continue;   // Channex refuses past dates for restrictions; the past is not for sale anyway
                }
                $availability[] = [
                    'property_id' => $snapshot->externalPropertyId,
                    'room_type_id' => $snapshot->externalRoomTypeId,
                    'date' => $day->date,
                    'availability' => max(0, $day->available),
                ];
                foreach ($day->ratePlans as $plan) {
                    $restrictions[] = self::restrictionValue($snapshot->externalPropertyId, $day->date, $plan);
                }
            }
        }

        $warnings = [];
        if ($availability !== []) {
            $warnings = [...$warnings, ...$this->warnings($this->send('post', '/availability', ['values' => $availability]))];
        }
        if ($restrictions !== []) {
            $warnings = [...$warnings, ...$this->warnings($this->send('post', '/restrictions', ['values' => $restrictions]))];
        }

        return $warnings;
    }

    /**
     * One rate plan on one date, as Channex takes it. ⚠️ NO PRICE → NOT FOR SALE: a night with no rate in Vyrobel is sent as
     * stop-sell with no rate, never as the rate plan's default of 0.00. The rate is an integer in minor units (Channex accepts that
     * form — "20000 = 200.00"), so no float ever touches it.
     *
     * @return array<string, mixed>
     */
    public static function restrictionValue(string $externalPropertyId, string $date, AriRatePlanSnapshot $plan): array
    {
        $value = [
            'property_id' => $externalPropertyId,
            'rate_plan_id' => $plan->externalRatePlanId,
            'date' => $date,
            'min_stay_arrival' => max(1, (int) ($plan->minStay ?? 1)),
            'max_stay' => max(0, (int) ($plan->maxStay ?? 0)),
            'closed_to_arrival' => $plan->closedToArrival,
            'closed_to_departure' => $plan->closedToDeparture,
            'stop_sell' => $plan->stopSell || $plan->priceMinor === null,
        ];
        if ($plan->priceMinor !== null) {
            $value['rate'] = max(0, $plan->priceMinor);
        }

        return $value;
    }

    public function createProperty(array $attributes): string
    {
        return $this->newId($this->send('post', '/properties', ['property' => $attributes]));
    }

    public function createRoomType(array $attributes): string
    {
        return $this->newId($this->send('post', '/room_types', ['room_type' => $attributes]));
    }

    public function createRatePlan(array $attributes): string
    {
        return $this->newId($this->send('post', '/rate_plans', ['rate_plan' => $attributes]));
    }

    public function createWebhook(array $attributes): string
    {
        return $this->newId($this->send('post', '/webhooks', ['webhook' => $attributes]));
    }

    public function listChannels(string $externalPropertyId): array
    {
        $data = $this->send('get', '/channels', ['filter' => ['property_id' => $externalPropertyId], 'pagination' => ['limit' => 100]])->json('data');

        $out = [];
        foreach (is_array($data) ? $data : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $a = is_array($item['attributes'] ?? null) ? $item['attributes'] + $item : $item;   // nested or flat — the docs do not say
            $id = $item['id'] ?? $a['id'] ?? null;
            if (! is_string($id) || $id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'code' => is_string($a['channel'] ?? null) ? $a['channel'] : '',
                'title' => is_string($a['title'] ?? null) ? $a['title'] : '',
                'is_active' => (bool) ($a['is_active'] ?? false),
            ];
        }

        return $out;
    }

    public function setChannelActive(string $externalChannelId, bool $active): void
    {
        $this->send('post', '/channels/'.rawurlencode($externalChannelId).'/'.($active ? 'activate' : 'deactivate'), []);
    }

    public function oneTimeToken(string $externalPropertyId, string $username): string
    {
        $token = $this->send('post', '/auth/one_time_token', [
            'one_time_token' => ['property_id' => $externalPropertyId, 'username' => $username],
        ])->json('data.token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Channex answered without a one-time token.');
        }

        return $token;
    }

    public function bookingRevision(string $revisionId): array
    {
        return self::flatten($this->send('get', '/booking_revisions/'.rawurlencode($revisionId), [])->json('data'));
    }

    public function bookingFeed(string $externalPropertyId): array
    {
        $data = $this->send('get', '/booking_revisions/feed', [
            'filter' => ['property_id' => $externalPropertyId],
            'order' => ['inserted_at' => 'asc'],
            'pagination' => ['limit' => 100],
        ])->json('data');

        $out = [];
        foreach (is_array($data) ? $data : [] as $item) {
            $flat = self::flatten($item);
            if (($flat['id'] ?? '') !== '') {
                $out[] = $flat;
            }
        }

        return $out;
    }

    public function acknowledgeRevision(string $revisionId): void
    {
        $this->send('post', '/booking_revisions/'.rawurlencode($revisionId).'/ack', []);
    }

    public function ping(): void
    {
        $this->send('get', '/properties', ['pagination' => ['limit' => 1]]);
    }

    /**
     * `{"id": …, "attributes": {…}}` → the attributes with the id beside them (the revision's own id, which is what is acknowledged).
     *
     * @return array<string, mixed>
     */
    private static function flatten(mixed $item): array
    {
        if (! is_array($item)) {
            return [];
        }
        $attributes = is_array($item['attributes'] ?? null) ? $item['attributes'] : [];
        $id = $item['id'] ?? $attributes['id'] ?? null;

        return ['id' => is_string($id) ? $id : ''] + $attributes;
    }

    /** @param array<string, mixed> $body */
    private function send(string $method, string $path, array $body): Response
    {
        if (! ChannexConfig::ready()) {
            throw new ChannexNotSetUp(ChannexConfig::problems());
        }

        $response = $method === 'get'
            ? $this->http()->get($path, $body)
            : $this->http()->post($path, $body);

        if ($response->failed()) {
            throw new ChannexRequestFailed($method, $path, $response->status(), self::errorText($response));
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(ChannexConfig::baseUrl())
            ->withHeaders(['user-api-key' => ChannexConfig::apiKey()])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(30)
            ->withoutRedirecting();
    }

    private function newId(Response $response): string
    {
        $id = $response->json('data.id');
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Channex created the record but its answer carried no id.');
        }

        return $id;
    }

    /** @return list<string> */
    private function warnings(Response $response): array
    {
        $warnings = $response->json('meta.warnings');
        if (! is_array($warnings)) {
            return [];
        }

        return array_values(array_map(
            fn ($w): string => mb_substr(is_string($w) ? $w : (string) json_encode($w), 0, 300),
            $warnings,
        ));
    }

    /** Channex's own error code and field messages, short — never the request (which may carry a guest's booking). */
    private static function errorText(Response $response): string
    {
        $errors = $response->json('errors');
        if (! is_array($errors)) {
            return '';
        }
        $text = (string) ($errors['code'] ?? $errors['title'] ?? '');
        if (isset($errors['details'])) {
            $text .= ' '.json_encode($errors['details']);
        }

        return mb_substr(trim($text), 0, 300);
    }

    /** Today where the property is — the first date Channex will take. */
    private function today(Channel $channel): string
    {
        $tz = (string) (Property::query()->whereKey($channel->property_id)->value('timezone') ?: 'UTC');

        try {
            return CarbonImmutable::now($tz)->toDateString();
        } catch (\Throwable) {
            return CarbonImmutable::now('UTC')->toDateString();
        }
    }
}
