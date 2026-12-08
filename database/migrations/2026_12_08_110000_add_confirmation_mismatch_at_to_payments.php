<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-08 (Release 2 · A4). When Stripe reports a card payment as succeeded for a different amount or currency than the
 * payment we were waiting for, the payment is NOT counted as paid (`FolioService::settlePayment()`): it stays `pending`
 * and this column records when the mismatch was seen. The details ride in `metadata.confirmation_mismatch`.
 * The unpaid-booking sweep never releases a booking whose payment carries it — the guest did pay something — and the
 * reconciliation lists every one until a person settles it by hand.
 * ⚠️ Additive only — one nullable column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->timestamp('confirmation_mismatch_at')->nullable()->after('processed_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('confirmation_mismatch_at');
        });
    }
};
