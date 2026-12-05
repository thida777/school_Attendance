<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A third attendance status: "permission" (ច្បាប់), away with the school's permission.
 * It counts as a missed lesson in the rate, but parents get no absence alert and it is never "unexplained".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->enum('status', ['present', 'absent', 'permission'])->default('present')->change();
        });
        Schema::table('attendance_corrections', function (Blueprint $table) {
            $table->enum('old_status', ['present', 'absent', 'permission'])->change();
            $table->enum('new_status', ['present', 'absent', 'permission'])->change();
        });
    }

    public function down(): void
    {
        DB::table('attendance_records')->where('status', 'permission')->update(['status' => 'absent']);
        DB::table('attendance_corrections')->where('old_status', 'permission')->update(['old_status' => 'absent']);
        DB::table('attendance_corrections')->where('new_status', 'permission')->update(['new_status' => 'absent']);

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->enum('status', ['present', 'absent'])->default('present')->change();
        });
        Schema::table('attendance_corrections', function (Blueprint $table) {
            $table->enum('old_status', ['present', 'absent'])->change();
            $table->enum('new_status', ['present', 'absent'])->change();
        });
    }
};
