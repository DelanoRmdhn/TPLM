<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Rombel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HomeroomTest extends TestCase
{
    use RefreshDatabase;

    private User $wali;

    private Rombel $rombel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->wali = User::factory()->create(['role' => Role::Guru, 'name' => 'Bu Wali']);
        $this->rombel = Rombel::findOrCreateByName('4A');
        $this->rombel->update(['homeroom_teacher_id' => $this->wali->id]);
    }

    private function siswa(array $attrs = []): User
    {
        return User::factory()->create(['role' => Role::Siswa, 'rombel_id' => $this->rombel->id, ...$attrs]);
    }

    public function test_admin_menetapkan_wali_kelas(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $guru = User::factory()->create(['role' => Role::Guru, 'name' => 'Pak Budi']);
        $rombel4B = Rombel::findOrCreateByName('4B');

        $this->actingAs($admin)->put("/admin/rombel/{$rombel4B->id}/wali", ['homeroom_teacher_id' => $guru->id])
            ->assertSessionHas('status', 'Pak Budi sekarang wali kelas 4B.');
        $this->assertSame($guru->id, $rombel4B->fresh()->homeroom_teacher_id);

        // Hanya guru aktif
        $siswa = $this->siswa();
        $this->actingAs($admin)->put("/admin/rombel/{$rombel4B->id}/wali", ['homeroom_teacher_id' => $siswa->id])
            ->assertSessionHasErrors(['homeroom_teacher_id' => 'Guru tidak ditemukan atau belum aktif.']);

        $this->actingAs($admin)->put("/admin/rombel/{$rombel4B->id}/wali", ['homeroom_teacher_id' => ''])
            ->assertSessionHas('status', 'Wali kelas 4B dikosongkan.');
        $this->assertNull($rombel4B->fresh()->homeroom_teacher_id);
    }

    public function test_wali_kelas_reset_kata_sandi_siswanya(): void
    {
        $ani = $this->siswa(['name' => 'Ani']);

        $this->actingAs($this->wali)->get('/guru/beranda')->assertSee('Wali kelas 4A');
        $this->actingAs($this->wali)->get('/guru/wali')->assertOk()->assertSee('Ani');

        $response = $this->actingAs($this->wali)->post("/guru/wali/siswa/{$ani->id}/reset-kata-sandi")
            ->assertSessionHas('temporary_password');

        $password = $response->getSession()->get('temporary_password')['password'];
        $ani->refresh();
        $this->assertTrue(Hash::check($password, $ani->password));
        $this->assertTrue($ani->must_change_password);
    }

    public function test_guru_bukan_wali_tidak_bisa_reset(): void
    {
        $guruLain = User::factory()->create(['role' => Role::Guru]);
        $ani = $this->siswa();
        $siswa4B = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => Rombel::findOrCreateByName('4B')->id]);

        $this->actingAs($guruLain)->post("/guru/wali/siswa/{$ani->id}/reset-kata-sandi")->assertForbidden();
        // Wali 4A tidak bisa mereset siswa 4B
        $this->actingAs($this->wali)->post("/guru/wali/siswa/{$siswa4B->id}/reset-kata-sandi")->assertForbidden();
        $this->actingAs($ani)->post("/guru/wali/siswa/{$ani->id}/reset-kata-sandi")->assertForbidden();

        $this->assertFalse($ani->fresh()->must_change_password);
    }

    public function test_guru_tanpa_rombel_wali_melihat_penjelasan(): void
    {
        $guru = User::factory()->create(['role' => Role::Guru]);

        $this->actingAs($guru)->get('/guru/wali')->assertOk()->assertSee('Kamu belum menjadi wali kelas');
        $this->actingAs($guru)->get('/guru/beranda')->assertDontSee('Wali kelas 4A');
    }
}
