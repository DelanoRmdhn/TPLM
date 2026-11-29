<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Rombel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomMembershipTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $guru;

    private Rombel $rombel4A;

    private Rombel $rombel4B;

    private Classroom $kelas4A;

    private Classroom $kelas4B;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->guru = User::factory()->create(['role' => Role::Guru]);
        $this->rombel4A = Rombel::findOrCreateByName('4A');
        $this->rombel4B = Rombel::findOrCreateByName('4B');
        $this->kelas4A = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'name' => 'Matematika 4A', 'rombel_id' => $this->rombel4A->id]);
        $this->kelas4B = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'name' => 'Matematika 4B', 'rombel_id' => $this->rombel4B->id]);
    }

    public function test_siswa_baru_dari_admin_otomatis_masuk_kelas_rombelnya(): void
    {
        $this->actingAs($this->admin)->post('/admin/akun', [
            'role' => 'siswa', 'name' => 'Citra', 'username' => '0099000001', 'rombel' => '4A',
        ]);

        $citra = User::where('username', '0099000001')->first();
        $this->assertTrue($this->kelas4A->hasStudent($citra));
        $this->assertFalse($this->kelas4B->hasStudent($citra));

        $citra->update(['must_change_password' => false]);
        $this->actingAs($citra)->get('/siswa/beranda')->assertSee('Matematika 4A');
    }

    public function test_siswa_tidak_masuk_kelas_yang_sudah_diarsipkan(): void
    {
        $arsip = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'rombel_id' => $this->rombel4A->id, 'archived_at' => now()]);

        $citra = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => $this->rombel4A->id]);

        $this->assertTrue($this->kelas4A->hasStudent($citra));
        $this->assertFalse($arsip->hasStudent($citra));
    }

    public function test_pindah_rombel_memindahkan_kelas_berjalan_tapi_riwayat_tetap(): void
    {
        $ani = User::factory()->create(['role' => Role::Siswa, 'name' => 'Ani', 'username' => '0099000002', 'rombel_id' => $this->rombel4A->id]);
        $arsip = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'rombel_id' => $this->rombel4A->id]);
        $arsip->students()->attach($ani);
        $arsip->update(['archived_at' => now()]);
        // Ditambahkan guru secara manual lewat NISN ke kelas rombel lain
        $ekskul = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'name' => 'Pramuka 5A', 'rombel_id' => Rombel::findOrCreateByName('5A')->id]);
        $ekskul->students()->attach($ani);

        $this->actingAs($this->admin)->put("/admin/akun/{$ani->id}", [
            'role' => 'siswa', 'name' => 'Ani', 'username' => '0099000002', 'rombel' => '4B',
        ])->assertRedirect('/admin/akun');

        $this->assertFalse($this->kelas4A->hasStudent($ani));
        $this->assertTrue($this->kelas4B->hasStudent($ani));
        $this->assertTrue($arsip->hasStudent($ani), 'Kelas arsip (riwayat nilai) tidak diubah');
        $this->assertTrue($ekskul->hasStudent($ani), 'Anggota tambahan manual tidak disentuh');
    }

    public function test_siswa_nonaktif_tidak_dihitung_di_pengumpulan_dan_rekap(): void
    {
        $ani = User::factory()->create(['role' => Role::Siswa, 'name' => 'Ani', 'rombel_id' => $this->rombel4A->id]);
        $pindah = User::factory()->create(['role' => Role::Siswa, 'name' => 'Pindah Sekolah', 'rombel_id' => $this->rombel4A->id]);
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas4A->id]);

        // Akun dinonaktifkan; keanggotaan kelasnya tetap ada (untuk riwayat), tapi tidak dihitung
        $pindah->update(['is_active' => false]);
        $this->assertTrue($this->kelas4A->hasStudent($pindah));

        $this->actingAs($this->guru)->get("/kelas/{$this->kelas4A->id}/tugas/{$tugas->id}")
            ->assertSee('Belum mengumpulkan (1)')
            ->assertSee('Ani')
            ->assertDontSee('Pindah Sekolah');

        $this->actingAs($this->guru)->get("/kelas/{$this->kelas4A->id}/rekap")->assertDontSee('Pindah Sekolah');
        $this->actingAs($this->guru)->get("/kelas/{$this->kelas4A->id}/anggota")->assertSee('Siswa (1)');
        $this->actingAs($this->guru)->get('/guru/beranda')->assertSee('1 siswa');
    }

    public function test_siswa_diaktifkan_lagi_kembali_terhitung(): void
    {
        $ani = User::factory()->create(['role' => Role::Siswa, 'name' => 'Ani', 'rombel_id' => $this->rombel4A->id, 'is_active' => false]);
        $this->assertFalse($this->kelas4A->hasStudent($ani));

        $this->actingAs($this->admin)->post("/admin/akun/{$ani->id}/aktifkan");

        $this->assertTrue($this->kelas4A->hasStudent($ani));
    }
}
