<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji asap (smoke test) SQA di atas data contoh sekolah lengkap (DemoSchoolSeeder):
 * setiap halaman tiap peran harus terbuka tanpa error, akses silang antar peran ditolak,
 * dan setiap notifikasi mengarah ke halaman yang bisa dibuka (di host yang sama).
 */
class SqaSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /** @param  list<string>  $urls */
    private function assertPagesOk(User $user, array $urls): void
    {
        foreach ($urls as $url) {
            $status = $this->actingAs($user)->get($url)->status();
            $this->assertSame(200, $status, "{$user->role->value} membuka {$url} mendapat {$status}");
        }
    }

    public function test_semua_halaman_siswa_terbuka(): void
    {
        $ani = $this->user('0012345601');
        $urls = ['/siswa/beranda', '/siswa/tugas', '/siswa/nilai', '/notifikasi', '/akun'];

        foreach ($ani->classrooms as $kelas) {
            $urls[] = "/kelas/{$kelas->id}";
            $urls[] = "/kelas/{$kelas->id}/anggota";
            $urls[] = "/kelas/{$kelas->id}/forum";
            // Tugas terjadwal memang belum bisa dibuka siswa (PB-21)
            foreach ($kelas->assignments()->published()->get() as $tugas) {
                $urls[] = "/kelas/{$kelas->id}/tugas/{$tugas->id}";
            }
            foreach ($kelas->materials as $materi) {
                $urls[] = "/kelas/{$kelas->id}/materi/{$materi->id}";
            }
        }

        $this->assertPagesOk($ani, $urls);
    }

    public function test_semua_halaman_guru_terbuka(): void
    {
        $siti = $this->user('198701012010011001');
        $urls = ['/guru/beranda', '/guru/buat-kelas', '/guru/penilaian', '/guru/rekap', '/guru/wali', '/notifikasi', '/akun'];

        foreach ($siti->teachingClassrooms()->with(['assignments', 'materials', 'students'])->get() as $kelas) {
            $urls[] = "/kelas/{$kelas->id}";
            $urls[] = "/kelas/{$kelas->id}/anggota";
            $urls[] = "/kelas/{$kelas->id}/rekap";
            $urls[] = "/kelas/{$kelas->id}/rekap/unduh";
            $urls[] = "/kelas/{$kelas->id}/forum";
            if (! $kelas->isArchived()) {
                foreach ($kelas->announcements as $pengumuman) {
                    $urls[] = "/kelas/{$kelas->id}/pengumuman/{$pengumuman->id}/ubah";
                }
                $urls[] = "/kelas/{$kelas->id}/ubah";
                $urls[] = "/kelas/{$kelas->id}/tugas/buat";
                $urls[] = "/kelas/{$kelas->id}/materi/buat";
            }
            foreach ($kelas->assignments as $tugas) {
                $urls[] = "/kelas/{$kelas->id}/tugas/{$tugas->id}";
                if (! $kelas->isArchived()) {
                    $urls[] = "/kelas/{$kelas->id}/tugas/{$tugas->id}/ubah";
                }
                $urls[] = "/kelas/{$kelas->id}/tugas/{$tugas->id}/siswa/{$kelas->students->first()->id}";
            }
            foreach ($kelas->materials as $materi) {
                $urls[] = "/kelas/{$kelas->id}/materi/{$materi->id}";
            }
        }

        $this->assertPagesOk($siti, $urls);
    }

    public function test_semua_halaman_admin_terbuka(): void
    {
        $admin = $this->user('admin');
        $siswa = $this->user('0012345601');

        $this->assertPagesOk($admin, [
            '/admin/beranda', '/admin/akun', '/admin/akun?status=menunggu', '/admin/akun?peran=guru&status=aktif',
            '/admin/akun/tambah', "/admin/akun/{$siswa->id}/ubah", '/admin/impor', '/admin/impor/template/siswa',
            '/admin/kelas', '/admin/kelas?status=arsip', '/admin/mapel', '/admin/rombel', '/notifikasi', '/akun',
        ]);
    }

    public function test_akses_silang_antar_peran_ditolak(): void
    {
        $ani = $this->user('0012345601');
        $siti = $this->user('198701012010011001');
        $agus = $this->user('198903152015021002');
        $admin = $this->user('admin');
        $kelasSiti = $siti->teachingClassrooms()->notArchived()->first();
        $tugasSiti = $kelasSiti->assignments()->first();
        $kelas4B = Classroom::where('name', 'PJOK 4B')->first();

        // Siswa ke halaman guru/admin, dan ke kelas rombel lain
        foreach (['/guru/beranda', '/guru/penilaian', '/guru/wali', '/admin/beranda', "/kelas/{$kelasSiti->id}/rekap", "/kelas/{$kelasSiti->id}/ubah", "/kelas/{$kelas4B->id}"] as $url) {
            $this->assertSame(403, $this->actingAs($ani)->get($url)->status(), "siswa {$url}");
        }

        // Guru ke kelas guru lain & halaman admin/siswa
        foreach (["/kelas/{$kelasSiti->id}", "/kelas/{$kelasSiti->id}/rekap", "/kelas/{$kelasSiti->id}/tugas/{$tugasSiti->id}/ubah", '/admin/akun', '/siswa/beranda'] as $url) {
            $this->assertSame(403, $this->actingAs($agus)->get($url)->status(), "guru lain {$url}");
        }

        // Admin tidak membuka isi kelas (nilai siswa)
        foreach (["/kelas/{$kelasSiti->id}", "/kelas/{$kelasSiti->id}/rekap", '/guru/beranda', '/siswa/nilai'] as $url) {
            $this->assertSame(403, $this->actingAs($admin)->get($url)->status(), "admin {$url}");
        }
    }

    public function test_setiap_notifikasi_mengarah_ke_halaman_yang_bisa_dibuka(): void
    {
        foreach (['0012345601', '198701012010011001', 'admin'] as $username) {
            $user = $this->user($username);
            $this->assertNotEmpty($user->notifications, "{$username} punya notifikasi contoh");

            foreach ($user->notifications as $notification) {
                $target = $this->actingAs($user)->post("/notifikasi/{$notification->id}/baca")->headers->get('Location');

                // Tetap di host aplikasi yang sedang dibuka (kalau pindah host, cookie sesi hilang = diminta login)
                $this->assertStringStartsWith(url('/'), $target, "{$username}: {$notification->data['message']}");
                $path = substr($target, strlen(url('')));
                $this->assertSame(200, $this->actingAs($user)->get($path)->status(), "{$username} membuka {$path}");
            }
        }
    }

    public function test_tidak_ada_query_n_plus_1_di_halaman_utama(): void
    {
        $violations = [];
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) use (&$violations) {
            $violations[$model::class.'::'.$relation] = true;
        });
        Model::preventLazyLoading();

        $pages = [
            '0012345601' => ['/siswa/beranda', '/siswa/tugas', '/siswa/nilai', '/notifikasi'],
            '198701012010011001' => ['/guru/beranda', '/guru/penilaian', '/guru/rekap', '/guru/wali'],
            'admin' => ['/admin/beranda', '/admin/akun', '/admin/kelas', '/admin/rombel', '/admin/mapel'],
        ];
        foreach ($pages as $username => $urls) {
            $this->assertPagesOk($this->user($username), $urls);
        }

        Model::preventLazyLoading(false);
        $this->assertSame([], array_keys($violations), 'Relasi dimuat satu per satu (N+1)');
    }
}
