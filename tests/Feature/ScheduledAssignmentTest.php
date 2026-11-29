<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Rombel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Jadwal terbit tugas (FR-17, PB-21): tugas terjadwal tersembunyi dari siswa sampai waktunya,
 * lalu siswa diberi tahu sekali saat tugas terbit.
 */
class ScheduledAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $ani;

    private Classroom $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-11-30 08:00'));

        $rombel = Rombel::findOrCreateByName('4A');
        $this->guru = User::factory()->create(['role' => Role::Guru]);
        $this->ani = User::factory()->create(['role' => Role::Siswa, 'name' => 'Ani', 'rombel_id' => $rombel->id]);
        $this->kelas = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'rombel_id' => $rombel->id, 'name' => 'Matematika 4A']);
        $this->kelas->addRombel($rombel);
    }

    private function terjadwal(array $attrs = []): Assignment
    {
        return Assignment::factory()->scheduled()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan Terjadwal', ...$attrs]);
    }

    private function formTugas(array $overrides = []): array
    {
        return [
            'title' => 'Latihan Terjadwal',
            'due_at' => '2026-12-04T23:59',
            'max_score' => 100,
            'publish_mode' => 'jadwal',
            'publish_at' => '2026-12-01T07:00',
            ...$overrides,
        ];
    }

    public function test_guru_menjadwalkan_tugas_tanpa_mengabari_siswa_dulu(): void
    {
        $this->actingAs($this->guru)->post("/kelas/{$this->kelas->id}/tugas", $this->formTugas())
            ->assertRedirect()
            ->assertSessionHas('status', 'Tugas akan terbit Selasa, 1 Desember 2026 jam 07.00 WIB.');

        $tugas = Assignment::sole();
        $this->assertSame('2026-12-01 07:00', $tugas->publish_at->format('Y-m-d H:i'));
        $this->assertTrue($tugas->isScheduled());
        $this->assertSame(0, $this->ani->notifications()->count());

        $this->actingAs($this->guru)->get("/kelas/{$this->kelas->id}")
            ->assertSee('Latihan Terjadwal')
            ->assertSee('Terjadwal 1 Des, 07.00');
    }

    public function test_tugas_terjadwal_tersembunyi_dari_siswa_termasuk_lewat_url(): void
    {
        $tugas = $this->terjadwal();

        foreach (["/kelas/{$this->kelas->id}", '/siswa/beranda', '/siswa/tugas'] as $url) {
            $this->actingAs($this->ani)->get($url)->assertOk()->assertDontSee('Latihan Terjadwal');
        }
        $this->actingAs($this->ani)->get("/kelas/{$this->kelas->id}/tugas/{$tugas->id}")->assertNotFound();
        $this->actingAs($this->ani)->post("/kelas/{$this->kelas->id}/tugas/{$tugas->id}/kumpul", ['body' => 'Jawabanku'])->assertNotFound();
        $this->assertSame(0, $tugas->submissions()->count());

        // Belum masuk rekap nilai guru
        $this->actingAs($this->guru)->get("/kelas/{$this->kelas->id}/rekap")->assertOk()->assertDontSee('Latihan Terjadwal');
    }

    public function test_validasi_waktu_terbit(): void
    {
        $url = "/kelas/{$this->kelas->id}/tugas";

        $this->actingAs($this->guru)->post($url, $this->formTugas(['publish_at' => '']))
            ->assertSessionHasErrors(['publish_at' => 'Waktu terbit wajib diisi.']);
        $this->actingAs($this->guru)->post($url, $this->formTugas(['publish_at' => '2026-11-29T07:00']))
            ->assertSessionHasErrors(['publish_at' => 'Waktu terbit harus setelah waktu sekarang.']);
        $this->actingAs($this->guru)->post($url, $this->formTugas(['publish_at' => '2026-12-05T07:00']))
            ->assertSessionHasErrors(['publish_at' => 'Waktu terbit harus sebelum tenggat.']);

        // "Terbitkan sekarang" mengabaikan isi kolom waktu terbit
        $this->actingAs($this->guru)->post($url, $this->formTugas(['publish_mode' => 'sekarang', 'publish_at' => '2026-11-29T07:00']))
            ->assertSessionHasNoErrors();
        $this->assertNull(Assignment::sole()->publish_at);
    }

    public function test_saat_waktunya_tiba_tugas_muncul_dan_siswa_dikabari_sekali(): void
    {
        $tugas = $this->terjadwal(['publish_at' => now()->addHours(2)]);

        $this->artisan('tugas:terbitkan')->assertSuccessful();
        $this->assertSame(0, $this->ani->notifications()->count());

        $this->travel(2)->hours();

        $this->actingAs($this->ani)->get('/siswa/tugas')->assertSee('Latihan Terjadwal');
        $this->actingAs($this->ani)->get("/kelas/{$this->kelas->id}/tugas/{$tugas->id}")->assertOk();

        $this->artisan('tugas:terbitkan')->assertSuccessful();
        $this->artisan('tugas:terbitkan')->assertSuccessful();
        $this->assertSame(['Tugas baru: Latihan Terjadwal (Matematika)'], $this->ani->notifications()->pluck('data')->pluck('message')->all());
        $this->assertNotNull($tugas->fresh()->announced_at);
    }

    public function test_pengingat_tenggat_tidak_dikirim_sebelum_tugas_terbit(): void
    {
        $this->terjadwal(['publish_at' => now()->addHours(3), 'due_at' => now()->addHours(10)]);

        $this->artisan('tugas:ingatkan')->assertSuccessful();

        $this->assertSame(0, $this->ani->notifications()->count());
    }

    public function test_guru_mengubah_tugas_terjadwal_jadi_terbit_sekarang(): void
    {
        $tugas = $this->terjadwal();

        $this->actingAs($this->guru)->put("/kelas/{$this->kelas->id}/tugas/{$tugas->id}", $this->formTugas([
            'due_at' => $tugas->due_at->format('Y-m-d\TH:i'),
            'publish_mode' => 'sekarang',
        ]))->assertSessionHas('status', 'Tugas berhasil diterbitkan.');

        $this->assertNull($tugas->fresh()->publish_at);
        $this->assertSame(1, $this->ani->notifications()->count());
    }

    public function test_tugas_yang_sudah_terbit_tidak_bisa_dijadwalkan_ulang(): void
    {
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Sudah Terbit']);

        $this->actingAs($this->guru)->get("/kelas/{$this->kelas->id}/tugas/{$tugas->id}/ubah")->assertDontSee('Waktu terbit');
        $this->actingAs($this->guru)->put("/kelas/{$this->kelas->id}/tugas/{$tugas->id}", $this->formTugas([
            'title' => 'Sudah Terbit',
            'due_at' => $tugas->due_at->format('Y-m-d\TH:i'),
        ]))->assertSessionHasNoErrors();

        $this->assertNull($tugas->fresh()->publish_at);
    }
}
