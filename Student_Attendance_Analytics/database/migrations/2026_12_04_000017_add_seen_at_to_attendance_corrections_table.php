<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the teacher saw the admin's answer (approved / rejected) to a correction request.
 * Empty = a new answer: it is counted on the teacher's menu until they open Attendance History.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_corrections', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable()->after('decision_note');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_corrections', function (Blueprint $table) {
            $table->dropColumn('seen_at');
        });
    }
};
