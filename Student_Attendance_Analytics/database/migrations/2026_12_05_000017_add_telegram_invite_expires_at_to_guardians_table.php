<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Re-connecting a parent who is already on Telegram (new phone or account): the admin makes a
 * new QR code that works for 10 minutes. Normal invites (printed cards) have no end time: null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->timestamp('telegram_invite_expires_at')->nullable()->after('telegram_invite');
        });
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->dropColumn('telegram_invite_expires_at');
        });
    }
};
