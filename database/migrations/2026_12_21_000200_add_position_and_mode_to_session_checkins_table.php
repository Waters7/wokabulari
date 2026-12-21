<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Daftar hadir acara memuat jabatan dan cara hadir (onsite/online) setiap hadirin. */
    public function up(): void
    {
        Schema::table('session_checkins', function (Blueprint $table) {
            $table->string('position', 150)->nullable()->after('institution');
            $table->string('attendance_mode', 10)->default('onsite')->after('position');
        });
    }

    public function down(): void
    {
        Schema::table('session_checkins', function (Blueprint $table) {
            $table->dropColumn(['position', 'attendance_mode']);
        });
    }
};
