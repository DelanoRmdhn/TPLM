<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Classroom;
use App\Models\Rombel;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Gabung kelas pakai kode (FR-09, PB-28): kode 6 karakter, guru bisa mengganti atau mematikannya.
 */
class JoinClassroomTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $ani;

    private Classroom $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->guru = User::factory()->create(['role' => Role::Guru]);
        // Ani dari rombel lain, jadi belum otomatis masuk kelas ini
        $this->ani = User::factory()->create(['role' => Role::Siswa, 'name' => 'Ani', 'rombel_id' => Rombel::findOrCreateByName('4B')->id]);
        $this->kelas = Classroom::factory()->create([
            'teacher_id' => $this->guru->id,
            'rombel_id' => Rombel::findOrCreateByName('4A')->id,
            'name' => 'Matematika 4A',
            'join_code' => 'AB3K9P',
        ]);
    }

    private function gabung(string $code)
    {
        return $this->actingAs($this->ani)->post('/siswa/gabung-kelas', ['code' => $code]);
    }

    public function test_kelas_baru_otomatis_punya_kode_unik(): void
    {
        $this->actingAs($this->guru)->post('/guru/kelas', [
            'nama_kelas' => 'IPAS 4A',
            'mata_pelajaran' => Subject::firstOrCreate(['name' => 'IPAS'])->id,
            'rombel' => Rombel::findOrCreateByName('4A')->id,
            'tahun_ajaran' => Classroom::academicYearOptions()[0],
        ])->assertRedirect();

        $kode = Classroom::where('name', 'IPAS 4A')->value('join_code');
        $this->assertMatchesRegularExpression('/^['.Classroom::JOIN_CODE_CHARACTERS.']{6}$/', $kode);
        $this->assertNotSame('AB3K9P', $kode);
    }

    public function test_siswa_gabung_pakai_kode_huruf_kecil_atau_berspasi(): void
    {
        $this->gabung(' ab3-k9p ')
            ->assertRedirect("/kelas/{$this->kelas->id}")
            ->assertSessionHas('status', 'Kamu bergabung ke kelas Matematika 4A.');

        $this->assertTrue($this->kelas->hasStudent($this->ani));
        $this->actingAs($this->ani)->get("/kelas/{$this->kelas->id}")->assertOk();
        $this->actingAs($this->ani)->get('/siswa/beranda')->assertSee('Matematika 4A');
    }

    public function test_kode_salah_atau_kosong_ditolak(): void
    {
        $this->gabung('ZZZZZZ')->assertSessionHasErrors(['code' => 'Kode kelas tidak ditemukan. Cek lagi ke guru.']);
        $this->gabung('')->assertSessionHasErrors(['code' => 'Isi kode kelas dulu.']);

        $this->assertFalse($this->kelas->hasStudent($this->ani));
    }

    public function test_sudah_anggota_langsung_dibawa_ke_kelas(): void
    {
        $this->kelas->students()->attach($this->ani->id);

        $this->gabung('AB3K9P')
            ->assertRedirect("/kelas/{$this->kelas->id}")
            ->assertSessionHas('status', 'Kamu sudah ada di kelas ini.');

        $this->assertSame(1, $this->kelas->students()->count());
    }

    public function test_kode_dimatikan_atau_kelas_arsip_tidak_bisa_dipakai(): void
    {
        $this->actingAs($this->guru)->delete("/kelas/{$this->kelas->id}/kode")
            ->assertSessionHas('status', 'Kode kelas dimatikan.');
        $this->assertNull($this->kelas->fresh()->join_code);
        $this->gabung('AB3K9P')->assertSessionHasErrors(['code' => 'Kode kelas tidak ditemukan. Cek lagi ke guru.']);

        $arsip = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'join_code' => 'ARS1PZ', 'archived_at' => now()]);
        $this->gabung('ARS1PZ')->assertSessionHasErrors(['code' => 'Kode kelas tidak ditemukan. Cek lagi ke guru.']);
        $this->assertFalse($arsip->hasStudent($this->ani));
    }

    public function test_guru_mengganti_kode_dan_kode_lama_tidak_berlaku(): void
    {
        $this->actingAs($this->guru)->post("/kelas/{$this->kelas->id}/kode")->assertRedirect();

        $baru = $this->kelas->fresh()->join_code;
        $this->assertNotSame('AB3K9P', $baru);
        $this->gabung('AB3K9P')->assertSessionHasErrors('code');
        $this->gabung($baru)->assertSessionHasNoErrors();
        $this->assertTrue($this->kelas->hasStudent($this->ani));
    }

    public function test_kode_hanya_terlihat_dan_diatur_guru_pengajar(): void
    {
        $guruLain = User::factory()->create(['role' => Role::Guru]);
        $this->kelas->students()->attach($this->ani->id);

        $this->actingAs($this->guru)->get("/kelas/{$this->kelas->id}")->assertSee('AB3K9P');
        $this->actingAs($this->ani)->get("/kelas/{$this->kelas->id}")->assertOk()->assertDontSee('AB3K9P');

        $this->actingAs($this->ani)->post("/kelas/{$this->kelas->id}/kode")->assertForbidden();
        $this->actingAs($guruLain)->delete("/kelas/{$this->kelas->id}/kode")->assertForbidden();
        $this->assertSame('AB3K9P', $this->kelas->fresh()->join_code);
    }

    public function test_percobaan_kode_dibatasi(): void
    {
        foreach (range(1, 10) as $i) {
            $this->gabung('SALAH'.$i)->assertSessionHasErrors('code');
        }

        $this->gabung('AB3K9P')->assertStatus(429);
        $this->assertFalse($this->kelas->hasStudent($this->ani));
    }
}
