<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-08 (Release 2 · A7 — his answer: a failed subscription payment gets a 7-day grace, then read-only).
 *  · `past_due_since` — when the subscription first became `past_due` (set and cleared by the Subscription model, so every writer
 *    of `status` is covered). The grace is counted from it (`SubscriptionStatus::GRACE_DAYS`).
 *  · `past_due_notices` — which of the reminder days (0, 3, 6) were handed to the mailer for THIS failure, so none is sent twice.
 * ⚠️ Additive only — two nullable columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->timestamp('past_due_since')->nullable()->after('current_period_end');
            $table->json('past_due_notices')->nullable()->after('past_due_since');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['past_due_since', 'past_due_notices']);
        });
    }
};
