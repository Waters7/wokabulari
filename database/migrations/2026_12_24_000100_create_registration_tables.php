<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pendaftaran kelas magang dari halaman depan: periode (tanggal, bahasa, syarat, dokumen), pendaftar, dan berkasnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->unsignedTinyInteger('min_age')->nullable();
            $table->text('requirements')->nullable();
            $table->json('documents')->nullable();
            $table->timestamps();
            $table->index(['opens_at', 'closes_at']);
        });

        Schema::create('language_registration_period', function (Blueprint $table) {
            $table->foreignId('registration_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('language_id')->constrained()->restrictOnDelete();
            $table->primary(['registration_period_id', 'language_id'], 'language_registration_period_primary');
        });

        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('language_id')->constrained()->restrictOnDelete();
            $table->string('code', 12)->unique();
            $table->string('name', 150);
            $table->string('phone', 20);
            $table->string('email', 150)->nullable();
            $table->string('gender', 10);
            $table->date('birth_date');
            $table->string('school_name', 150);
            $table->string('major', 100)->nullable();
            $table->string('language_level', 20);
            $table->text('motivation')->nullable();
            $table->string('guardian_name', 150)->nullable();
            $table->string('guardian_relationship', 20)->nullable();
            $table->string('guardian_phone', 20)->nullable();
            $table->timestamp('guardian_consented_at')->nullable();
            $table->timestamp('consented_at');
            $table->string('consent_version', 10);
            $table->string('locale', 5)->default('id');
            $table->string('status', 20)->default('submitted');
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            // Akun peserta yang dibuat (atau dihubungkan) dari pendaftaran ini.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['registration_period_id', 'phone']);
            $table->index(['registration_period_id', 'status']);
        });

        Schema::create('registration_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100);
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_documents');
        Schema::dropIfExists('registrations');
        Schema::dropIfExists('language_registration_period');
        Schema::dropIfExists('registration_periods');
    }
};
