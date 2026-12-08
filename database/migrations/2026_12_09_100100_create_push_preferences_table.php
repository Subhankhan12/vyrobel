<?php

use App\Services\NotificationPreferences;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release 2 · B — `push_preferences`: the PUSH column of Notification preferences, one row per (user, event) that was saved.
 *
 * ⚠️ WHY NOT A THIRD VALUE IN `notification_preferences.channel`: that column is an enum of ('in_app', 'email'), and widening an enum
 *    is a column CHANGE — `ops/release.sh migrate` refuses it (RULES.md, 2026-11-13: additive migrations only). So the push choice
 *    has its own table, read and written only through {@see NotificationPreferences} (the same gate as the other two channels).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_preferences', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('event_key');                          // constrained to the catalog by the service
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_preferences');
    }
};
