<?php

use App\Actions\System\ReplaceDialectText;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Rapikan teks dialek buatan sistem yang sudah tersimpan (lencana, notifikasi, survei). */
    public function up(): void
    {
        app(ReplaceDialectText::class)->handle();
    }

    public function down(): void
    {
        // Teks lama tidak dikembalikan.
    }
};
