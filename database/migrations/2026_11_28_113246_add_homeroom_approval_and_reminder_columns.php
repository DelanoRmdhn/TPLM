<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - rombels.homeroom_teacher_id: wali kelas, boleh reset kata sandi & menyetujui pendaftaran siswa rombelnya.
     * - users.awaiting_approval: akun dari pendaftaran mandiri yang belum disetujui
     *   (beda dengan akun yang sengaja dinonaktifkan admin).
     * - assignments.reminded_at: pengingat H-1 tenggat sudah dikirim, supaya tidak dobel.
     */
    public function up(): void
    {
        Schema::table('rombels', function (Blueprint $table) {
            $table->foreignId('homeroom_teacher_id')->nullable()->after('grade_level')->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('awaiting_approval')->default(false)->after('is_active');
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('due_at');
        });

        // Guru yang sudah mendaftar dan belum diaktifkan sebelum kolom ini ada = menunggu persetujuan
        DB::table('users')->where('role', 'guru')->where('is_active', false)
            ->whereNotExists(fn ($q) => $q->selectRaw(1)->from('classrooms')->whereColumn('classrooms.teacher_id', 'users.id'))
            ->update(['awaiting_approval' => true]);
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropColumn('reminded_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('awaiting_approval');
        });

        Schema::table('rombels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('homeroom_teacher_id');
        });
    }
};
