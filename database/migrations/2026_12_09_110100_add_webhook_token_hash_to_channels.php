<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release 2 · C — how an inbound Channex webhook proves it is Channex. When Vyrobel registers a property's webhook it hands Channex a
 * random token to send back as a header on every delivery (Channex: custom headers are "sent verbatim on every request"). Only the
 * token's SHA-256 is kept — enough to check a delivery, useless to forge one. Null = no webhook registered → every delivery refused.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table): void {
            $table->char('webhook_token_hash', 64)->nullable()->after('credentials');
        });
    }

    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table): void {
            $table->dropColumn('webhook_token_hash');
        });
    }
};
