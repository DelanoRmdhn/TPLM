<?php

use App\Models\Classroom;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gabung kelas pakai kode (FR-09, PB-28): kode 6 karakter unik per kelas. Kosong = kode dimatikan guru.
     * Kelas yang sudah ada langsung dibuatkan kode (kecuali yang diarsipkan).
     */
    public function up(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->string('join_code', 6)->nullable()->unique()->after('academic_year');
        });

        DB::table('classrooms')->whereNull('archived_at')->orderBy('id')->pluck('id')->each(
            fn (int $id) => DB::table('classrooms')->where('id', $id)->update(['join_code' => Classroom::generateJoinCode()])
        );
    }

    public function down(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropUnique(['join_code']);
            $table->dropColumn('join_code');
        });
    }
};
