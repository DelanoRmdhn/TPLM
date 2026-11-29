<?php

namespace App\Services;

use App\Models\Classroom;
use App\Models\User;

/**
 * Keanggotaan kelas mengikuti rombel siswa (PB-07):
 * - siswa aktif otomatis masuk semua kelas berjalan milik rombelnya (mis. siswa pindahan, hasil impor,
 *   pendaftaran yang sudah disetujui), tanpa guru perlu menambah ulang;
 * - pindah rombel: keluar dari kelas berjalan rombel lama, masuk kelas berjalan rombel baru.
 * Kelas yang sudah diarsipkan tidak diubah (riwayat nilai tetap). Anggota yang ditambahkan manual lewat NISN
 * ke kelas rombel lain juga tidak disentuh. Pengumpulan & nilai tidak pernah dihapus.
 */
class ClassroomMembership
{
    public function sync(User $student, ?int $previousRombelId = null): void
    {
        if ($previousRombelId !== null && $previousRombelId !== $student->rombel_id) {
            $student->classrooms()->detach(
                Classroom::notArchived()->where('rombel_id', $previousRombelId)->pluck('id')
            );
        }

        if (! $student->is_active || $student->rombel_id === null) {
            return;
        }

        $student->classrooms()->syncWithoutDetaching(
            Classroom::notArchived()->where('rombel_id', $student->rombel_id)->pluck('id')
        );
    }
}
