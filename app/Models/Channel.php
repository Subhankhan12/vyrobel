<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A connection from a property to a channel-manager provider (Channex at launch) — the OTA
 * credential vault. `credentials` is ENCRYPTED at rest (convention #5): the provider API key /
 * per-property token is never stored in plaintext, and `settings` must never carry secrets.
 *
 * @property array<string, mixed>|null $settings
 */
class Channel extends Model
{
    /** Release 2 · C — the header Channex sends back on every webhook delivery (set when Vyrobel registers the webhook). */
    public const WEBHOOK_TOKEN_HEADER = 'X-Vyrobel-Channex-Token';

    use BelongsToOrganization, HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'property_id',
        'provider',
        'name',
        'external_property_id',
        'credentials',
        'webhook_token_hash',
        'settings',
        'commission_pct',
        'status',
        'last_synced_at',
        'last_error',
    ];

    /** Never in an array or JSON form of the row (a log line, an export). */
    protected $hidden = ['credentials', 'webhook_token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted',
            'settings' => 'array',
            'commission_pct' => 'decimal:2',
            'last_synced_at' => 'datetime',
        ];
    }

    /** Release 2 · C — does this delivery carry the token Vyrobel gave Channex for this channel? Constant-time; none set → no. */
    public function webhookTokenMatches(?string $presented): bool
    {
        $hash = $this->webhook_token_hash;

        return is_string($hash) && strlen($hash) === 64 && is_string($presented) && $presented !== ''
            && hash_equals($hash, hash('sha256', $presented));
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<ChannelMapping, $this>
     */
    public function mappings(): HasMany
    {
        return $this->hasMany(ChannelMapping::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
