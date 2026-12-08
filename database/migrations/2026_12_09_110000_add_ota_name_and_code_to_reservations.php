<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release 2 · C — which channel sold a booking that came in through Channex ("Booking.com", "Airbnb" …), and the channel's OWN
 * booking code: the number the guest quotes at the desk and the one the OTA's extranet searches by. `ota_reservation_id` stays
 * Channex's booking id, which is what makes an import idempotent. Additive; both nullable (every other booking has neither).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->string('ota_name', 60)->nullable()->after('ota_reservation_id');
            $table->string('ota_code', 100)->nullable()->after('ota_name');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn(['ota_name', 'ota_code']);
        });
    }
};
