<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Push\PushDevices;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Release 2 · B — one browser or device a person switched push on for. Personal (a user's, not a tenant's); written only by
 * {@see PushDevices}. The endpoint and the two keys are what it takes (with the site's private key) to send that device a
 * message, so they are stored ENCRYPTED; `endpoint_hash` keeps one row per device.
 *
 * @property string $id
 * @property string $user_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $public_key
 * @property string $auth_token
 * @property string $content_encoding
 * @property string|null $device_label
 * @property Carbon|null $last_sent_at
 * @property Carbon|null $last_failed_at
 * @property string|null $last_failure
 * @property int $failures
 */
class PushSubscription extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id',
        'endpoint',
        'endpoint_hash',
        'public_key',
        'auth_token',
        'content_encoding',
        'device_label',
        'last_sent_at',
        'last_failed_at',
        'last_failure',
        'failures',
    ];

    /** Never in an array or JSON form of the row (a log line, an export): the three values that let someone push to the device. */
    protected $hidden = ['endpoint', 'public_key', 'auth_token'];

    protected function casts(): array
    {
        return [
            'endpoint' => 'encrypted',
            'public_key' => 'encrypted',
            'auth_token' => 'encrypted',
            'last_sent_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'failures' => 'integer',
        ];
    }

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
