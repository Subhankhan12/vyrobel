<?php

use App\Models\PushSubscription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release 2 · B — `push_subscriptions`: one row per browser or device a person switched push on for ({@see PushSubscription}).
 * Personal, like `notification_preferences` (a user's, not a tenant's), and gone with the user (cascade).
 *
 *   · endpoint / public_key / auth_token — what the browser gave; stored ENCRYPTED (the model's casts): with the site's private key
 *     they are what it takes to send that device a message
 *   · endpoint_hash — sha256 of the endpoint, so one device is one row (a second person signing in on the same browser takes it over)
 *   · device_label — "Chrome · macOS", worked out on the server from the browser's own description; never the raw description
 *   · last_sent_at / last_failed_at / last_failure / failures — what the last sends did (the HTTP status only, never a message)
 *
 * Additive: a new table, nothing else changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->text('public_key');
            $table->text('auth_token');
            $table->string('content_encoding', 16)->default('aes128gcm');
            $table->string('device_label', 80)->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->string('last_failure', 40)->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
