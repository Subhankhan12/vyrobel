<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\NotificationPreferences;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Release 2 · B — one person's PUSH choice for one event (the third column of Notification preferences). Personal, not a tenant's.
 * Read and written only through {@see NotificationPreferences} — the same gate, the same catalogue, the same always-on rule.
 */
class PushPreference extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id',
        'event_key',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
