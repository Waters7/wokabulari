<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Absen QR tanpa login untuk acara (mis. penutupan): peserta/pengajar dikenali dari No. HP, tamu mengisi data. */
    public function up(): void
    {
        Schema::table('learning_sessions', function (Blueprint $table) {
            $table->string('public_checkin_token', 40)->nullable()->unique()->after('ended_at');
            $table->timestamp('public_checkin_opens_at')->nullable()->after('public_checkin_token');
            $table->timestamp('public_checkin_closes_at')->nullable()->after('public_checkin_opens_at');
        });

        Schema::create('session_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('attendee_type', 20)->index();
            $table->string('name', 150);
            $table->string('institution', 150)->nullable();
            $table->string('phone', 20);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
            $table->unique(['learning_session_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_checkins');

        Schema::table('learning_sessions', function (Blueprint $table) {
            $table->dropUnique(['public_checkin_token']);
            $table->dropColumn(['public_checkin_token', 'public_checkin_opens_at', 'public_checkin_closes_at']);
        });
    }
};
