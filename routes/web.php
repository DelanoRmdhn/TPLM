<?php

use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ClassroomController as AdminClassroomController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\RegistrationSettingController;
use App\Http\Controllers\Admin\RombelController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\AnnouncementCommentController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AssignmentCommentController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ClassroomMemberController;
use App\Http\Controllers\ClassroomPageController;
use App\Http\Controllers\Guru\AssignmentController as GuruAssignmentController;
use App\Http\Controllers\Guru\ClassroomController;
use App\Http\Controllers\Guru\GradeController;
use App\Http\Controllers\Guru\GradingController;
use App\Http\Controllers\Guru\HomeroomController;
use App\Http\Controllers\Guru\RecapController;
use App\Http\Controllers\Guru\TopicController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Siswa\BerandaController as SiswaBerandaController;
use App\Http\Controllers\Siswa\JoinClassroomController;
use App\Http\Controllers\Siswa\SubmissionController;
use App\Http\Controllers\Siswa\TaskController;
use App\Http\Controllers\SubmissionFileController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

// Hanya untuk yang belum login
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    // M01d, M01e: pendaftaran mandiri (hanya saat dibuka admin)
    Route::get('/daftar', [RegisterController::class, 'show'])->name('register');
    Route::post('/daftar', [RegisterController::class, 'store'])->middleware('throttle:20,1')->name('register.store');
    Route::get('/daftar/berhasil', [RegisterController::class, 'success'])->name('register.success');
});

// Harus login
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // M01c: buat kata sandi baru (login pertama / setelah direset)
    Route::get('/kata-sandi/baru', [NewPasswordController::class, 'create'])->name('password.create');
    Route::post('/kata-sandi/baru', [NewPasswordController::class, 'store'])->name('password.store');

    // Semua halaman di bawah ini: kata sandi awal harus sudah diganti
    Route::middleware('password.changed')->group(function () {

        // S14: akun saya & ganti kata sandi (semua peran)
        Route::get('/akun', [AccountSettingsController::class, 'show'])->name('akun');
        Route::put('/akun/kata-sandi', [AccountSettingsController::class, 'updatePassword'])->name('akun.password');

        // Notifikasi (semua peran)
        Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifikasi.index');
        Route::post('/notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifikasi.read-all');
        Route::post('/notifikasi/{id}/baca', [NotificationController::class, 'read'])->whereUuid('id')->name('notifikasi.read');

        // Siswa
        Route::middleware('role:siswa')->prefix('siswa')->name('siswa.')->group(function () {
            Route::get('/beranda', SiswaBerandaController::class)->name('beranda');
            Route::get('/tugas', [TaskController::class, 'index'])->name('tugas');
            Route::get('/nilai', [TaskController::class, 'grades'])->name('nilai');

            // PB-28: gabung kelas pakai kode (dibatasi supaya kode tidak bisa ditebak-tebak)
            Route::post('/gabung-kelas', JoinClassroomController::class)->middleware('throttle:10,1')->name('gabung');
        });

        // Guru
        Route::middleware('role:guru')->prefix('guru')->name('guru.')->group(function () {
            Route::get('/beranda', [ClassroomController::class, 'index'])->name('beranda');
            Route::get('/buat-kelas', [ClassroomController::class, 'create'])->name('buat-kelas');
            Route::post('/kelas', [ClassroomController::class, 'store'])->name('kelas.store');

            // Menu Penilaian & Rekap
            Route::get('/penilaian', [GradingController::class, 'index'])->name('penilaian');
            Route::get('/rekap', [RecapController::class, 'index'])->name('rekap');

            // Wali kelas: reset kata sandi siswa rombelnya
            Route::get('/wali', [HomeroomController::class, 'index'])->name('wali');
            Route::post('/wali/siswa/{student}/reset-kata-sandi', [HomeroomController::class, 'resetPassword'])->name('wali.reset-password');
        });

        // Kelas: guru pengajar & siswa anggota (dicek di ClassroomPolicy)
        Route::middleware('role:guru,siswa')->scopeBindings()->group(function () {
            // M03a/M03b: halaman kelas
            Route::get('/kelas/{classroom}', [ClassroomPageController::class, 'show'])->name('kelas.show');

            // S13: anggota kelas
            Route::get('/kelas/{classroom}/anggota', [ClassroomMemberController::class, 'index'])->name('kelas.anggota');

            // S1, PB-19, PB-20: forum kelas (baca semua anggota, komentar guru & siswa)
            Route::get('/kelas/{classroom}/forum', [AnnouncementController::class, 'index'])->name('kelas.forum');
            Route::post('/kelas/{classroom}/pengumuman/{announcement}/komentar', [AnnouncementCommentController::class, 'store'])->name('kelas.pengumuman.komentar');

            // M03c/M03c2: buka materi & file
            Route::get('/kelas/{classroom}/materi/{material}', [MaterialController::class, 'show'])
                ->whereNumber('material')->name('kelas.materi.show');
            Route::get('/lampiran/{attachment}', [AttachmentController::class, 'show'])->name('lampiran.show');

            // M05 (siswa) / M06 (guru): buka tugas
            Route::get('/kelas/{classroom}/tugas/{assignment}', [AssignmentController::class, 'show'])
                ->whereNumber('assignment')->name('kelas.tugas.show');

            // Foto/file pengumpulan (siswa pemilik & guru pengajar)
            Route::get('/berkas-pengumpulan/{file}', [SubmissionFileController::class, 'show'])->name('pengumpulan.file');
        });

        // M05: siswa kumpul tugas
        Route::middleware('role:siswa')->scopeBindings()->group(function () {
            Route::post('/kelas/{classroom}/tugas/{assignment}/kumpul', [SubmissionController::class, 'store'])->name('kelas.tugas.kumpul');
            Route::post('/kelas/{classroom}/tugas/{assignment}/batal', [SubmissionController::class, 'cancel'])->name('kelas.tugas.batal');

            // FR-22, PB-23: komentar pribadi siswa ke guru
            Route::post('/kelas/{classroom}/tugas/{assignment}/komentar', [AssignmentCommentController::class, 'storeByStudent'])->name('kelas.tugas.komentar');
        });

        // Kelola kelas: hanya guru pengajar
        Route::middleware('role:guru')->scopeBindings()->group(function () {
            // Ubah, arsipkan, pulihkan, hapus kelas
            Route::get('/kelas/{classroom}/ubah', [ClassroomController::class, 'edit'])->name('kelas.edit');
            Route::put('/kelas/{classroom}', [ClassroomController::class, 'update'])->name('kelas.update');
            Route::delete('/kelas/{classroom}', [ClassroomController::class, 'destroy'])->name('kelas.destroy');
            Route::post('/kelas/{classroom}/arsip', [ClassroomController::class, 'archive'])->name('kelas.archive');

            // PB-28: ganti atau matikan kode gabung kelas
            Route::post('/kelas/{classroom}/kode', [ClassroomController::class, 'resetJoinCode'])->name('kelas.kode.reset');
            Route::delete('/kelas/{classroom}/kode', [ClassroomController::class, 'disableJoinCode'])->name('kelas.kode.disable');
            Route::post('/kelas/{classroom}/pulihkan', [ClassroomController::class, 'restore'])->name('kelas.restore');

            // Rekap nilai kelas + unduh Excel
            Route::get('/kelas/{classroom}/rekap', [RecapController::class, 'show'])->name('kelas.rekap');
            Route::get('/kelas/{classroom}/rekap/unduh', [RecapController::class, 'download'])->name('kelas.rekap.unduh');

            Route::post('/kelas/{classroom}/anggota/rombel', [ClassroomMemberController::class, 'addRombel'])->name('kelas.anggota.rombel');
            Route::post('/kelas/{classroom}/anggota', [ClassroomMemberController::class, 'store'])->name('kelas.anggota.store');
            Route::delete('/kelas/{classroom}/anggota/{student}', [ClassroomMemberController::class, 'destroy'])->name('kelas.anggota.destroy');

            // PB-19, PB-20: kelola pengumuman & komentar forum
            Route::post('/kelas/{classroom}/pengumuman', [AnnouncementController::class, 'store'])->name('kelas.pengumuman.store');
            Route::get('/kelas/{classroom}/pengumuman/{announcement}/ubah', [AnnouncementController::class, 'edit'])->name('kelas.pengumuman.edit');
            Route::put('/kelas/{classroom}/pengumuman/{announcement}', [AnnouncementController::class, 'update'])->name('kelas.pengumuman.update');
            Route::delete('/kelas/{classroom}/pengumuman/{announcement}', [AnnouncementController::class, 'destroy'])->name('kelas.pengumuman.destroy');
            Route::post('/kelas/{classroom}/pengumuman/{announcement}/komentar-aktif', [AnnouncementController::class, 'toggleComments'])->name('kelas.pengumuman.toggle-komentar');
            Route::delete('/kelas/{classroom}/pengumuman/{announcement}/komentar/{comment}', [AnnouncementCommentController::class, 'destroy'])->name('kelas.pengumuman.komentar.destroy');

            // PB-09: topik
            Route::post('/kelas/{classroom}/topik', [TopicController::class, 'store'])->name('kelas.topik.store');
            Route::put('/kelas/{classroom}/topik/{topic}', [TopicController::class, 'update'])->name('kelas.topik.update');
            Route::delete('/kelas/{classroom}/topik/{topic}', [TopicController::class, 'destroy'])->name('kelas.topik.destroy');
            Route::post('/kelas/{classroom}/topik/{topic}/{direction}', [TopicController::class, 'move'])
                ->whereIn('direction', ['naik', 'turun'])->name('kelas.topik.move');

            // M04b: buat materi
            Route::get('/kelas/{classroom}/materi/buat', [MaterialController::class, 'create'])->name('kelas.materi.create');
            Route::post('/kelas/{classroom}/materi', [MaterialController::class, 'store'])->name('kelas.materi.store');
            Route::get('/kelas/{classroom}/materi/{material}/ubah', [MaterialController::class, 'edit'])->name('kelas.materi.edit');
            Route::put('/kelas/{classroom}/materi/{material}', [MaterialController::class, 'update'])->name('kelas.materi.update');
            Route::delete('/kelas/{classroom}/materi/{material}', [MaterialController::class, 'destroy'])->name('kelas.materi.destroy');

            // M04: buat tugas
            Route::get('/kelas/{classroom}/tugas/buat', [GuruAssignmentController::class, 'create'])->name('kelas.tugas.create');
            Route::post('/kelas/{classroom}/tugas', [GuruAssignmentController::class, 'store'])->name('kelas.tugas.store');
            Route::get('/kelas/{classroom}/tugas/{assignment}/ubah', [GuruAssignmentController::class, 'edit'])->name('kelas.tugas.edit');
            Route::put('/kelas/{classroom}/tugas/{assignment}', [GuruAssignmentController::class, 'update'])->name('kelas.tugas.update');
            Route::delete('/kelas/{classroom}/tugas/{assignment}', [GuruAssignmentController::class, 'destroy'])->name('kelas.tugas.destroy');
        });

        // M06: beri nilai (kepemilikan tugas & siswa dicek di GradeController)
        Route::middleware('role:guru')->group(function () {
            Route::get('/kelas/{classroom}/tugas/{assignment}/siswa/{student}', [GradeController::class, 'edit'])->name('kelas.tugas.nilai.edit');
            Route::put('/kelas/{classroom}/tugas/{assignment}/siswa/{student}', [GradeController::class, 'update'])->name('kelas.tugas.nilai.update');
            Route::post('/kelas/{classroom}/tugas/{assignment}/siswa/{student}/komentar', [AssignmentCommentController::class, 'storeByTeacher'])->name('kelas.tugas.nilai.komentar');
        });

        // Admin
        Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
            Route::get('/beranda', AdminDashboardController::class)->name('beranda');

            // Daftar kelas + pindah guru pengajar
            Route::get('/kelas', [AdminClassroomController::class, 'index'])->name('kelas.index');
            Route::put('/kelas/{classroom}/guru', [AdminClassroomController::class, 'updateTeacher'])->name('kelas.guru');

            // M08, M08c, M08d: kelola akun
            Route::get('/akun', [AccountController::class, 'index'])->name('akun.index');
            Route::get('/akun/tambah', [AccountController::class, 'create'])->name('akun.create');
            Route::post('/akun', [AccountController::class, 'store'])->name('akun.store');
            Route::get('/akun/{user}/ubah', [AccountController::class, 'edit'])->name('akun.edit');
            Route::put('/akun/{user}', [AccountController::class, 'update'])->name('akun.update');
            Route::post('/akun/{user}/nonaktifkan', [AccountController::class, 'deactivate'])->name('akun.deactivate');
            Route::post('/akun/{user}/aktifkan', [AccountController::class, 'activate'])->name('akun.activate');
            Route::post('/akun/{user}/reset-kata-sandi', [AccountController::class, 'resetPassword'])->name('akun.reset-password');

            // M08e: buka/tutup pendaftaran
            Route::put('/pendaftaran', [RegistrationSettingController::class, 'update'])->name('pendaftaran.update');

            // M08, M08b: impor Excel
            Route::get('/impor', [ImportController::class, 'index'])->name('impor.index');
            Route::get('/impor/template/{type}', [ImportController::class, 'template'])->name('impor.template');
            Route::post('/impor', [ImportController::class, 'store'])->name('impor.store');
            Route::get('/impor/cek', [ImportController::class, 'preview'])->name('impor.cek');
            Route::post('/impor/simpan', [ImportController::class, 'save'])->name('impor.simpan');
            Route::get('/impor/hasil', [ImportController::class, 'result'])->name('impor.hasil');
            Route::get('/impor/unduh', [ImportController::class, 'download'])->name('impor.unduh');

            // Daftar mata pelajaran (dikelola admin, dipakai form buat kelas)
            Route::get('/mapel', [SubjectController::class, 'index'])->name('mapel.index');
            Route::post('/mapel', [SubjectController::class, 'store'])->name('mapel.store');
            Route::put('/mapel/{subject}', [SubjectController::class, 'update'])->name('mapel.update');
            Route::delete('/mapel/{subject}', [SubjectController::class, 'destroy'])->name('mapel.destroy');

            // Daftar rombel (dikelola admin, isi awal 1A–6B)
            Route::get('/rombel', [RombelController::class, 'index'])->name('rombel.index');
            Route::post('/rombel', [RombelController::class, 'store'])->name('rombel.store');
            Route::put('/rombel/{rombel}', [RombelController::class, 'update'])->name('rombel.update');
            Route::put('/rombel/{rombel}/wali', [RombelController::class, 'updateHomeroomTeacher'])->name('rombel.wali');
            Route::delete('/rombel/{rombel}', [RombelController::class, 'destroy'])->name('rombel.destroy');
        });
    });
});
