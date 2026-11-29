<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jadwal terbit tugas (FR-17, PB-21).
     * publish_at kosong = langsung terbit. Tugas terjadwal tersembunyi dari siswa sampai publish_at,
     * lalu notifikasi "tugas baru" dikirim perintah tugas:terbitkan (announced_at = sudah dikabarkan).
     */
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->timestamp('publish_at')->nullable()->after('instructions');
            $table->timestamp('announced_at')->nullable()->after('publish_at');
            $table->index('publish_at');
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropIndex(['publish_at']);
            $table->dropColumn(['publish_at', 'announced_at']);
        });
    }
};
