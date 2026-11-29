<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Komentar pribadi pada tugas (FR-22, PB-23): satu percakapan per siswa per tugas,
     * hanya bisa dibaca siswa itu (student_id) dan guru pengajar kelas.
     */
    public function up(): void
    {
        Schema::create('assignment_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete(); // pemilik percakapan
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();  // siswa itu atau guru
            $table->text('body');
            $table->timestamps();

            $table->index(['assignment_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_comments');
    }
};
