<?php

declare(strict_types=1);

namespace App\Services\Channex;

use App\Models\Channel;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * In-memory, deterministic, inspectable {@see ChannelManagerClient} — what every test uses (and local development while CHANNEX_FAKE
 * is true). Never touches the network. ⚠️ NEVER bound on production (AppServiceProvider): there a fake would swallow every push and
 * report success.
 *
 * Bound as a container singleton, so the same instance receives calls made from inside a queued job (tests run the queue in-process)
 * and stays inspectable afterward via `app(ChannelManagerClient::class)`.
 */
class FakeChannexClient implements ChannelManagerClient
{
    /** @var list<array{channel: Channel, snapshot: AriSnapshot}> */
    private array $pushes = [];

    /** @var list<int> how many snapshots each pushAri / pushAriMany call carried (a full sync is ONE call) */
    public array $pushCalls = [];

    private int $callCount = 0;

    /**
     * When > 0, pushAri() throws for calls 1..failUntilCall (inclusive), then succeeds —
     * lets tests exercise retry/backoff/dead-letter against a real failure mode.
     */
    public int $failUntilCall = 0;

    /** When set, every setup / booking / channel call throws this message (a refused key, Channex down). */
    public ?string $failWith = null;

    /** When set, creating a record of THIS kind (property | room_type | rate_plan | webhook) throws — a connect failing half way. */
    public ?string $failCreating = null;

    /** @var list<string> warnings the next ARI push reports */
    public array $warnings = [];

    /** @var array<string, array<string, mixed>> what was created, by the id handed back: ['kind' => …, 'attributes' => …] */
    public array $created = [];

    /** @var array<string, list<array{id: string, code: string, title: string, is_active: bool}>> OTAs per Channex property */
    public array $otaChannels = [];

    /** @var array<string, array<string, mixed>> booking revisions by revision id (each: `id` + Channex attributes) */
    public array $revisions = [];

    /** @var list<string> revision ids acknowledged */
    public array $acknowledged = [];

    /** @var list<array{property_id: string, username: string}> one-time tokens handed out */
    public array $tokens = [];

    public function pushAri(Channel $channel, AriSnapshot $snapshot): void
    {
        $this->pushAriMany($channel, [$snapshot]);
    }

    public function pushAriMany(Channel $channel, array $snapshots): array
    {
        $this->callCount++;

        if ($this->callCount <= $this->failUntilCall) {
            throw new RuntimeException("FakeChannexClient: simulated failure on call {$this->callCount}.");
        }

        $this->pushCalls[] = count($snapshots);
        foreach ($snapshots as $snapshot) {
            $this->pushes[] = ['channel' => $channel, 'snapshot' => $snapshot];
        }

        return $this->warnings;
    }

    public function createProperty(array $attributes): string
    {
        return $this->create('property', $attributes);
    }

    public function createRoomType(array $attributes): string
    {
        return $this->create('room_type', $attributes);
    }

    public function createRatePlan(array $attributes): string
    {
        return $this->create('rate_plan', $attributes);
    }

    public function createWebhook(array $attributes): string
    {
        return $this->create('webhook', $attributes);
    }

    public function listChannels(string $externalPropertyId): array
    {
        $this->maybeFail();

        return $this->otaChannels[$externalPropertyId] ?? [];
    }

    public function setChannelActive(string $externalChannelId, bool $active): void
    {
        $this->maybeFail();
        foreach ($this->otaChannels as $propertyId => $list) {
            foreach ($list as $i => $ota) {
                if ($ota['id'] === $externalChannelId) {
                    $this->otaChannels[$propertyId][$i]['is_active'] = $active;

                    return;
                }
            }
        }
        throw new ChannexRequestFailed('post', '/channels/x/activate', 404, 'resource_not_found');
    }

    public function oneTimeToken(string $externalPropertyId, string $username): string
    {
        $this->maybeFail();
        $this->tokens[] = ['property_id' => $externalPropertyId, 'username' => $username];

        return 'ott-'.Str::lower(Str::random(24));
    }

    public function bookingRevision(string $revisionId): array
    {
        $this->maybeFail();
        if (! isset($this->revisions[$revisionId])) {
            throw new ChannexRequestFailed('get', '/booking_revisions/x', 404, 'resource_not_found');
        }

        return $this->revisions[$revisionId];
    }

    public function bookingFeed(string $externalPropertyId): array
    {
        $this->maybeFail();

        return array_values(array_filter(
            $this->revisions,
            fn (array $r): bool => ($r['property_id'] ?? null) === $externalPropertyId && ! in_array($r['id'], $this->acknowledged, true),
        ));
    }

    public function acknowledgeRevision(string $revisionId): void
    {
        $this->maybeFail();
        $this->acknowledged[] = $revisionId;
    }

    public function ping(): void
    {
        $this->maybeFail();
    }

    /** @return list<array{channel: Channel, snapshot: AriSnapshot}> */
    public function pushes(): array
    {
        return $this->pushes;
    }

    /** @return list<array{channel: Channel, snapshot: AriSnapshot}> */
    public function pushesFor(string $roomTypeId): array
    {
        return array_values(array_filter(
            $this->pushes,
            fn (array $push): bool => $push['snapshot']->roomTypeId === $roomTypeId,
        ));
    }

    public function pushCount(): int
    {
        return count($this->pushes);
    }

    public function callCount(): int
    {
        return $this->callCount;
    }

    /** @return array{channel: Channel, snapshot: AriSnapshot}|null */
    public function lastPush(): ?array
    {
        if ($this->pushes === []) {
            return null;
        }

        return $this->pushes[array_key_last($this->pushes)];
    }

    /** @return list<array<string, mixed>> the attributes of everything created of this kind, in order */
    public function createdOf(string $kind): array
    {
        return array_values(array_map(
            fn (array $c): array => $c['attributes'],
            array_filter($this->created, fn (array $c): bool => $c['kind'] === $kind),
        ));
    }

    public function reset(): void
    {
        $this->pushes = [];
        $this->pushCalls = [];
        $this->callCount = 0;
        $this->failUntilCall = 0;
        $this->failWith = null;
        $this->failCreating = null;
        $this->warnings = [];
        $this->created = [];
        $this->otaChannels = [];
        $this->revisions = [];
        $this->acknowledged = [];
        $this->tokens = [];
    }

    /** @param array<string, mixed> $attributes */
    private function create(string $kind, array $attributes): string
    {
        $this->maybeFail();
        if ($this->failCreating === $kind) {
            throw new ChannexRequestFailed('post', '/fake', 500, 'simulated failure creating a '.$kind);
        }
        $id = (string) Str::uuid();
        $this->created[$id] = ['kind' => $kind, 'attributes' => $attributes];

        return $id;
    }

    private function maybeFail(): void
    {
        if ($this->failWith !== null) {
            throw new ChannexRequestFailed('post', '/fake', 422, $this->failWith);
        }
    }
}
