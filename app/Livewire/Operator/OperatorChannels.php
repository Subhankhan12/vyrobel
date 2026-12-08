<?php

declare(strict_types=1);

namespace App\Livewire\Operator;

use App\Livewire\Operator\Concerns\FormatsOperatorData;
use App\Models\Channel;
use App\Models\ChannelMapping;
use App\Models\OverbookingConflict;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\SyncJob;
use App\Models\Unit;
use App\Services\Channex\ChannexSetupService;
use App\Services\OverbookingConflictService;
use App\Support\Channex\ChannexConfig;
use App\Support\Guest\GuestName;
use App\Support\I18n\LocalDate;
use App\Support\Operator\OperatorWorkspace;
use App\Support\Owner\OwnerBookingsReader;
use App\Support\Property\PropertyContext;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Operator CHANNELS — the OTA channel manager. Tenant-scoped, the person's properties only (#38); the route is Pro-gated
 * (`plan.feature:channels`).
 *
 * Release 2 · C — REAL NOW, and still honest about every state:
 *   • Channex not set up (no key on the server) → says so; no control pretends to work.
 *   • per property: not connected → Connect; connecting → says so; connected → what is mapped, when everything was last sent,
 *     the OTAs Channex holds for it (Booking.com, Airbnb, Expedia, Vrbo, any other) with each one's on/off; failed → the reason.
 *   • the four OTAs' rows count REAL bookings from each (`reservations.ota_name`) and say where each is on — never a figure
 *     Channex did not give (#39), never "mapped" before a mapping exists (#37).
 *   • Needs attention: the open overbooking conflicts (seat in a free unit, or mark settled) and bookings that could not be
 *     imported (try again) — VY-19.
 *   • Sync activity: the real sync jobs.
 * The page reads only Vyrobel's own rows: opening it never waits on Channex.
 */
#[Layout('components.layouts.operator')]
class OperatorChannels extends Component
{
    use FormatsOperatorData;

    public function render(): View
    {
        $orgId = app(TenantContext::class)->id();
        $propertyIds = $orgId === null ? [] : app(PropertyContext::class)->accessibleIds();

        $monthStart = CarbonImmutable::today()->startOfMonth();
        $monthEnd = $monthStart->addMonth();
        $monthLabel = $monthStart->translatedFormat(LocalDate::pattern('M'));

        // REAL bookings by source this month, on the person's properties.
        $monthBookings = Reservation::query()
            ->whereIn('property_id', $propertyIds)
            ->whereDate('check_in', '>=', $monthStart->toDateString())
            ->whereDate('check_in', '<', $monthEnd->toDateString());
        $bySource = (clone $monthBookings)->selectRaw('source, COUNT(*) as c')->groupBy('source')->pluck('c', 'source');
        $byOta = (clone $monthBookings)->where('source', 'ota')->whereNotNull('ota_name')
            ->selectRaw('ota_name, COUNT(*) as c')->groupBy('ota_name')->pluck('c', 'ota_name');

        $totalBookings = (int) $bySource->sum();
        $directCount = (int) ($bySource['direct'] ?? 0);
        $directShare = $totalBookings > 0 ? (int) round($directCount / $totalBookings * 100) : 0;

        $properties = Property::query()->whereIn('id', $propertyIds)->orderBy('name')->get();
        $channels = Channel::query()->whereIn('property_id', $propertyIds)->where('provider', 'channex')->get()->keyBy('property_id');
        $channelIds = $channels->pluck('id')->all();

        $workspaceReadOnly = app(OperatorWorkspace::class)->isReadOnly();
        $user = auth()->user();
        $canManage = ! $workspaceReadOnly && $user !== null && $user->can('availability.manage');
        $canAssign = ! $workspaceReadOnly && $user !== null && $user->can('reservations.assign');

        $propertyRows = $properties->map(fn (Property $p): array => $this->propertyRow($p, $channels->get($p->getKey())))->all();
        $connectedCount = count(array_filter($propertyRows, fn (array $r): bool => $r['state'] === 'connected'));

        return view('livewire.operator.channels', [
            'viewer' => $this->viewer(),
            'monthLabel' => $monthLabel,
            'channex' => [
                'ready' => ChannexConfig::ready(),
                'mode' => ChannexConfig::mode(),
                'practice' => ChannexConfig::practice(),
            ],
            'canManage' => $canManage,
            'canAssign' => $canAssign,
            'stats' => [
                'ota_bookings' => (int) ($bySource['ota'] ?? 0),
                'total_bookings' => $totalBookings,
                'direct_share' => $directShare,
                'connected' => $connectedCount,
                'property_count' => $properties->count(),
            ],
            'direct' => ['bookings' => $directCount, 'share' => $directShare],
            'otas' => $this->otaRows($propertyRows, $byOta),
            'properties' => $propertyRows,
            'conflicts' => $this->conflictRows($propertyIds, $canAssign),
            'settlements' => OverbookingConflictService::SETTLEMENTS,
            'failedImports' => $this->failedImports($channelIds, $properties),
            'activity' => $this->activity($channelIds, $channels, $properties),
            'bookingMix' => $this->bookingMix($bySource, $totalBookings),
        ]);
    }

    /** @return array<string, mixed> */
    private function propertyRow(Property $property, ?Channel $channel): array
    {
        $row = ['id' => (string) $property->getKey(), 'name' => (string) $property->name, 'state' => 'none', 'channel' => null];
        if ($channel === null) {
            return $row;
        }

        $connect = SyncJob::query()->where('channel_id', $channel->getKey())->where('type', 'channex_connect')->latest('created_at')->first();
        $status = (string) $channel->status;
        $state = match (true) {
            $status === 'connected' => 'connected',
            $status === 'error' => 'error',
            $connect !== null && in_array($connect->status, ['pending', 'processing', 'failed'], true) => 'connecting',
            $connect !== null && $connect->status === 'dead_letter' => 'connect_failed',
            default => 'disconnected',
        };

        $settings = $channel->settings ?? [];
        $fullSyncAt = is_string($settings['full_sync_at'] ?? null) ? CarbonImmutable::parse($settings['full_sync_at']) : null;
        $otas = [];
        foreach (is_array($settings['otas'] ?? null) ? $settings['otas'] : [] as $ota) {
            if (! is_array($ota) || ! is_string($ota['id'] ?? null)) {
                continue;
            }
            $code = strtoupper((string) ($ota['code'] ?? ''));
            $otas[] = [
                'id' => $ota['id'],
                'code' => $code,
                'name' => ChannexConfig::OTAS[$code] ?? (string) ($ota['title'] ?? $code),
                'active' => (bool) ($ota['is_active'] ?? false),
            ];
        }

        $row['state'] = $state;
        $row['channel'] = [
            'id' => (string) $channel->getKey(),
            'error' => match ($state) {
                'error' => (string) ($channel->last_error ?: __('php/livewire/operator/operator_channels.needs_attention')),
                'connect_failed' => mb_substr((string) $connect->last_error, 0, 240),
                default => $status === 'connected' && is_string($channel->last_error) && $channel->last_error !== '' ? $channel->last_error : null,
            },
            'room_types' => ChannelMapping::query()->where('channel_id', $channel->getKey())->where('kind', ChannelMapping::KIND_ROOM_TYPE)->where('status', ChannelMapping::STATUS_ACTIVE)->count(),
            'rate_plans' => ChannelMapping::query()->where('channel_id', $channel->getKey())->where('kind', ChannelMapping::KIND_RATE_PLAN)->where('status', ChannelMapping::STATUS_ACTIVE)->count(),
            'full_sync_at' => $fullSyncAt?->diffForHumans(),
            'full_sync_allowed' => $fullSyncAt === null || $fullSyncAt->lte(CarbonImmutable::now()->subHours(ChannexSetupService::FULL_SYNC_MIN_HOURS)),
            'last_booking_at' => is_string($settings['last_booking_at'] ?? null) ? CarbonImmutable::parse($settings['last_booking_at'])->diffForHumans() : null,
            'otas_read' => is_string($settings['otas_read_at'] ?? null),
            'otas' => $otas,
        ];

        return $row;
    }

    /**
     * The four OTAs the product names, each with WHERE it is on (from the connected properties' real OTA lists) and its REAL bookings
     * this month. Nothing here is a figure Channex did not give.
     *
     * @param  list<array<string, mixed>>  $propertyRows
     * @param  Collection<array-key, int>  $byOta
     * @return list<array{code: string, name: string, on: int, off: int, bookings: int}>
     */
    private function otaRows(array $propertyRows, Collection $byOta): array
    {
        $rows = [];
        foreach (ChannexConfig::OTAS as $code => $name) {
            $on = 0;
            $off = 0;
            foreach ($propertyRows as $row) {
                if ($row['state'] !== 'connected') {
                    continue;
                }
                foreach ($row['channel']['otas'] as $ota) {
                    if ($ota['code'] === $code) {
                        $ota['active'] ? $on++ : $off++;
                    }
                }
            }
            $rows[] = ['code' => $code, 'name' => $name, 'on' => $on, 'off' => $off, 'bookings' => (int) ($byOta[$name] ?? 0)];
        }

        return $rows;
    }

    /**
     * VY-19 — the open overbooking conflicts on the person's properties, with the units each could be seated in.
     *
     * @param  list<string>  $propertyIds
     * @return list<array<string, mixed>>
     */
    private function conflictRows(array $propertyIds, bool $canAssign): array
    {
        $service = app(OverbookingConflictService::class);

        return $service->open()
            ->filter(fn (OverbookingConflict $c): bool => in_array((string) $c->property_id, $propertyIds, true))
            ->take(25)
            ->map(function (OverbookingConflict $c) use ($service, $canAssign): array {
                $reservation = Reservation::query()->with('leadGuest')->find($c->reservation_id);
                $in = CarbonImmutable::parse($c->check_in);
                $out = CarbonImmutable::parse($c->check_out);

                return [
                    'id' => (string) $c->getKey(),
                    'reservation_id' => (string) $c->reservation_id,
                    'reference' => (string) ($reservation->reference ?? ''),
                    'guest' => GuestName::display($reservation?->leadGuest),   // name only (#28)
                    'channel' => (string) ($reservation?->ota_name ?: OwnerBookingsReader::sourceLabel((string) ($reservation->source ?? 'ota'))),
                    'property' => (string) Property::query()->whereKey($c->property_id)->value('name'),
                    'room_type' => (string) RoomType::query()->whereKey($c->room_type_id)->value('name'),
                    'dates' => $in->translatedFormat(LocalDate::pattern('j M')).' – '.$out->translatedFormat(LocalDate::pattern('j M Y')),
                    'units' => $canAssign
                        ? $service->seatableUnits($c)->map(fn (Unit $u): array => [
                            'id' => (string) $u->getKey(),
                            'label' => trim((string) $u->code.' · '.(string) RoomType::query()->whereKey($u->room_type_id)->value('name')),
                        ])->all()
                        : [],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Bookings Channex sent that could not be imported after every retry (Channex keeps them unacknowledged): each can be tried again.
     *
     * @param  list<mixed>  $channelIds
     * @param  Collection<int, Property>  $properties
     * @return list<array{id: string, when: string, property: string, error: string}>
     */
    private function failedImports(array $channelIds, Collection $properties): array
    {
        $propertyByChannel = Channel::query()->whereIn('id', $channelIds)->pluck('property_id', 'id');
        $names = $properties->pluck('name', 'id');

        return SyncJob::query()
            ->whereIn('channel_id', $channelIds)
            ->where('type', 'booking_import')
            ->where('status', 'dead_letter')
            ->latest('dead_lettered_at')
            ->limit(20)
            ->get()
            ->map(fn (SyncJob $j): array => [
                'id' => (string) $j->getKey(),
                'when' => CarbonImmutable::parse($j->dead_lettered_at ?? $j->created_at)->diffForHumans(),
                'property' => (string) ($names[(string) ($propertyByChannel[(string) $j->channel_id] ?? '')] ?? ''),
                'error' => mb_substr((string) $j->last_error, 0, 240),
            ])
            ->all();
    }

    /**
     * The last sync jobs, as people read them. Real rows only.
     *
     * @param  list<mixed>  $channelIds
     * @param  Collection<array-key, Channel>  $channels
     * @param  Collection<int, Property>  $properties
     * @return list<array{label: string, property: string, status: string, when: string}>
     */
    private function activity(array $channelIds, Collection $channels, Collection $properties): array
    {
        $propertyByChannel = $channels->mapWithKeys(fn (Channel $c): array => [(string) $c->getKey() => (string) $c->property_id]);
        $names = $properties->pluck('name', 'id');

        return SyncJob::query()
            ->whereIn('channel_id', $channelIds)
            ->latest('created_at')
            ->limit(10)
            ->get()
            ->map(fn (SyncJob $j): array => [
                'label' => match ((string) $j->type) {
                    'ari_push' => __('php/livewire/operator/operator_channels.activity_ari_push'),
                    'ari_full_sync' => __('php/livewire/operator/operator_channels.activity_full_sync'),
                    'channex_connect' => __('php/livewire/operator/operator_channels.activity_connect'),
                    'booking_import' => __('php/livewire/operator/operator_channels.activity_booking'),
                    default => __('php/livewire/operator/operator_channels.activity_other'),
                },
                'property' => (string) ($names[$propertyByChannel[(string) $j->channel_id] ?? ''] ?? ''),
                'status' => match ((string) $j->status) {
                    'succeeded' => 'done',
                    'dead_letter' => 'failed',
                    'failed' => 'retrying',
                    default => 'waiting',
                },
                'when' => CarbonImmutable::parse($j->created_at)->diffForHumans(),
            ])
            ->all();
    }

    /**
     * The REAL booking mix by source — Direct + OTA + the rest, with real counts + shares. Never fabricated.
     *
     * @param  Collection<array-key, int>  $bySource
     * @return list<array{label: string, count: int, share: int}>
     */
    private function bookingMix(Collection $bySource, int $total): array
    {
        return $bySource
            ->map(fn (int $count, string $source): array => [
                'label' => OwnerBookingsReader::sourceLabel($source),
                'count' => $count,
                'share' => $total > 0 ? (int) round($count / $total * 100) : 0,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }
}
