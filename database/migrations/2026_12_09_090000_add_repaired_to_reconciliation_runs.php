<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release 2 · A9 (2026-12-08, his answer: "reconcile hourly, safe repairs only, never move money") — how many findings a run
 * REPAIRED, beside examined / agreed / disagreed / unchecked. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reconciliation_runs', function (Blueprint $table): void {
            $table->unsignedInteger('repaired')->default(0)->after('unchecked');
        });
    }

    public function down(): void
    {
        Schema::table('reconciliation_runs', function (Blueprint $table): void {
            $table->dropColumn('repaired');
        });
    }
};
