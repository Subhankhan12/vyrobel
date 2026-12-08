<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-08 (Release 2 · A2 — his answer "Server settings + one command": a test key set and a live key set). A Stripe
 * Price exists in ONE mode: a test-mode Price id means nothing to the live account, and the other way round. So each plan
 * holds two: `stripe_price_id` (the existing column — the TEST mode's, as it always was in practice) and this one, the LIVE
 * mode's. `Plan::stripePriceIdForMode()` reads the one STRIPE_MODE names. NULL until he creates the live Prices.
 * ⚠️ Additive only — one nullable column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->string('stripe_price_id_live')->nullable()->after('stripe_price_id');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('stripe_price_id_live');
        });
    }
};
