<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Rombel;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ringkasan aktivitas kelas untuk admin (FR-28, PB-27): jumlah tugas dan tingkat pengumpulan per kelas.
 */
class ClassroomActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Classroom $kelas;

    private User $ani;

    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $rombel = Rombel::findOrCreateByName('4A');
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $guru = User::factory()->create(['role' => Role::Guru]);
        $this->ani = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => $rombel->id]);
        $this->budi = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => $rombel->id]);
        $this->kelas = Classroom::factory()->create(['teacher_id' => $guru->id, 'rombel_id' => $rombel->id, 'name' => 'Matematika 4A']);
        $this->kelas->addRombel($rombel);
    }

    private function tugas(array $attrs = []): Assignment
    {
        return Assignment::factory()->create(['classroom_id' => $this->kelas->id, ...$attrs]);
    }

    private function kumpul(Assignment $tugas, User $siswa, bool $diserahkan = true): void
    {
        Submission::create(['assignment_id' => $tugas->id, 'student_id' => $siswa->id, 'submitted_at' => $diserahkan ? now() : null]);
    }

    public function test_jumlah_tugas_dan_tingkat_pengumpulan_per_kelas(): void
    {
        $latihan1 = $this->tugas();
        $latihan2 = $this->tugas();
        $this->tugas(['publish_at' => now()->addDay()]); // terjadwal: belum dihitung

        $this->kumpul($latihan1, $this->ani);
        // Dinilai tanpa pengumpulan (tugas lisan) tetap dihitung sudah dikerjakan
        Grade::create(['assignment_id' => $latihan1->id, 'student_id' => $this->budi->id, 'score' => 80]);
        // Pengumpulan yang dibatalkan tidak dihitung
        $this->kumpul($latihan2, $this->ani, diserahkan: false);
        // Siswa nonaktif tidak dihitung
        $nonaktif = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => $this->ani->rombel_id]);
        $this->kelas->students()->syncWithoutDetaching([$nonaktif->id]);
        $nonaktif->update(['is_active' => false]);

        // 2 tugas terbit x 2 siswa aktif = 4, yang dikerjakan 2
        $this->actingAs($this->admin)->get('/admin/kelas')
            ->assertOk()
            ->assertSeeInOrder(['Matematika 4A', '2 tugas', '50% dikumpulkan']);
    }

    public function test_kelas_tanpa_tugas_ditandai_belum_ada_tugas(): void
    {
        $this->actingAs($this->admin)->get('/admin/kelas')->assertSee('0 tugas')->assertSee('Belum ada tugas');
    }

    public function test_beranda_admin_menampilkan_gabungan_kelas_berjalan(): void
    {
        $latihan = $this->tugas();
        $this->kumpul($latihan, $this->ani);
        $this->kumpul($latihan, $this->budi);

        // Kelas arsip tidak ikut gabungan beranda
        $arsip = Classroom::factory()->create(['teacher_id' => $this->kelas->teacher_id, 'archived_at' => now()]);
        $arsip->students()->attach([$this->ani->id, $this->budi->id]);
        Assignment::factory()->create(['classroom_id' => $arsip->id]);

        $this->actingAs($this->admin)->get('/admin/beranda')
            ->assertOk()
            ->assertSeeInOrder(['Aktivitas kelas', '1 tugas', '100% dikumpulkan']);
    }

    public function test_hanya_admin_yang_melihat_ringkasan_semua_kelas(): void
    {
        $this->actingAs($this->ani)->get('/admin/kelas')->assertForbidden();
        $this->actingAs($this->kelas->teacher)->get('/admin/beranda')->assertForbidden();
    }
}
