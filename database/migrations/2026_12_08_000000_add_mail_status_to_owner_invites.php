<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-08 (his list: "Update the invitation status and confirmation message to accurately reflect the email delivery
 * status") — what happened to each invite's email: `sent` (handed to a real mail server), `not_sent` (email is off: the
 * invite was saved, nobody was told) or `failed` (the mail server refused or could not be reached), and when. NULL on an
 * invite made before this column existed: nothing is claimed for it. ⚠️ Additive only — two nullable columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_invites', function (Blueprint $table): void {
            $table->string('mail_status', 16)->nullable()->after('status');
            $table->timestamp('mail_status_at')->nullable()->after('mail_status');
        });
    }

    public function down(): void
    {
        Schema::table('owner_invites', function (Blueprint $table): void {
            $table->dropColumn(['mail_status', 'mail_status_at']);
        });
    }
};
