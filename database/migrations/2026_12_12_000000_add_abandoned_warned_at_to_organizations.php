<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-12 — DEC-5 "C" (the automatic clean-up of abandoned signups): when the warning email went out. Additive and nullable:
 * null means "never warned", and the clean-up deletes only an organisation warned at least `platform.abandoned_purge.grace_days`
 * ago that is still abandoned. Cleared again if the organisation stops being abandoned (someone signs in or confirms an email).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organizations', 'abandoned_warned_at')) {
            Schema::table('organizations', function (Blueprint $table): void {
                $table->timestamp('abandoned_warned_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('organizations', 'abandoned_warned_at')) {
            Schema::table('organizations', function (Blueprint $table): void {
                $table->dropColumn('abandoned_warned_at');
            });
        }
    }
};
