<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengajar pendamping per sesi: selain pengajar sesi, pengajar tim kelas yang ditandai di sini
     * ikut melihat dan mengelola sesi (membuka kode presensi, dokumentasi, mengakhiri sesi).
     */
    public function up(): void
    {
        Schema::create('learning_session_teacher', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['learning_session_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_session_teacher');
    }
};
