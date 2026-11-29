<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Assignment;
use App\Models\AssignmentComment;
use App\Models\Classroom;
use App\Models\Rombel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Komentar pribadi pada tugas (FR-22, PB-23): hanya siswa itu dan guru pengajar yang bisa membaca.
 */
class AssignmentCommentTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $ani;

    private User $budi;

    private Classroom $kelas;

    private Assignment $tugas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $rombel = Rombel::findOrCreateByName('4A');
        $this->guru = User::factory()->create(['role' => Role::Guru, 'name' => 'Bu Siti']);
        $this->ani = User::factory()->create(['role' => Role::Siswa, 'name' => 'Ani', 'rombel_id' => $rombel->id]);
        $this->budi = User::factory()->create(['role' => Role::Siswa, 'name' => 'Budi', 'rombel_id' => $rombel->id]);
        $this->kelas = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'rombel_id' => $rombel->id]);
        $this->kelas->addRombel($rombel);
        $this->tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan Pecahan']);
    }

    private function tugasUrl(string $suffix = ''): string
    {
        return "/kelas/{$this->kelas->id}/tugas/{$this->tugas->id}{$suffix}";
    }

    public function test_siswa_mengirim_komentar_pribadi_dan_guru_dikabari(): void
    {
        $this->actingAs($this->ani)->post($this->tugasUrl('/komentar'), ['body' => 'Bu, nomor 3 maksudnya bagaimana?'])
            ->assertRedirect(url($this->tugasUrl()).'#komentar')
            ->assertSessionHas('status', 'Komentar terkirim ke guru.');

        $komentar = AssignmentComment::sole();
        $this->assertSame([$this->ani->id, $this->ani->id], [$komentar->student_id, $komentar->author_id]);

        $notifikasi = $this->guru->notifications()->sole();
        $this->assertSame('Ani mengirim komentar pribadi di Latihan Pecahan', $notifikasi->data['message']);
        $this->actingAs($this->guru)->post("/notifikasi/{$notifikasi->id}/baca")
            ->assertRedirect(url($this->tugasUrl("/siswa/{$this->ani->id}")).'#komentar');

        $this->actingAs($this->guru)->get($this->tugasUrl())->assertSee('Komentar baru');
        $this->actingAs($this->guru)->get($this->tugasUrl("/siswa/{$this->ani->id}"))->assertSee('Bu, nomor 3 maksudnya bagaimana?');
    }

    public function test_guru_membalas_dan_siswa_dikabari(): void
    {
        AssignmentComment::factory()->create(['assignment_id' => $this->tugas->id, 'student_id' => $this->ani->id]);

        $this->actingAs($this->guru)->post($this->tugasUrl("/siswa/{$this->ani->id}/komentar"), ['body' => 'Lihat contoh di halaman 12, ya.'])
            ->assertRedirect(url($this->tugasUrl("/siswa/{$this->ani->id}")).'#komentar')
            ->assertSessionHas('status', 'Komentar terkirim ke Ani.');

        $this->assertSame(['Bu Siti membalas komentarmu di Latihan Pecahan'], $this->ani->notifications()->pluck('data')->pluck('message')->all());
        $this->actingAs($this->guru)->get($this->tugasUrl())->assertDontSee('Komentar baru');
        $this->actingAs($this->ani)->get($this->tugasUrl())
            ->assertSeeInOrder(['Bu, nomor 3 maksudnya bagaimana?', 'Lihat contoh di halaman 12, ya.']);
    }

    public function test_komentar_tidak_terlihat_siswa_lain(): void
    {
        AssignmentComment::factory()->create(['assignment_id' => $this->tugas->id, 'student_id' => $this->ani->id, 'body' => 'Rahasia Ani']);

        $this->actingAs($this->budi)->get($this->tugasUrl())->assertOk()->assertDontSee('Rahasia Ani');

        // Budi menulis di percakapannya sendiri, bukan di percakapan Ani
        $this->actingAs($this->budi)->post($this->tugasUrl('/komentar'), ['body' => 'Punya Budi']);
        $this->assertSame($this->budi->id, AssignmentComment::where('body', 'Punya Budi')->value('student_id'));
        $this->actingAs($this->ani)->get($this->tugasUrl())->assertDontSee('Punya Budi');
    }

    public function test_hanya_guru_pengajar_yang_bisa_membalas(): void
    {
        $guruLain = User::factory()->create(['role' => Role::Guru]);
        $bukanAnggota = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => Rombel::findOrCreateByName('4B')->id]);

        $this->actingAs($guruLain)->post($this->tugasUrl("/siswa/{$this->ani->id}/komentar"), ['body' => 'Halo'])->assertForbidden();
        $this->actingAs($this->guru)->post($this->tugasUrl("/siswa/{$bukanAnggota->id}/komentar"), ['body' => 'Halo'])->assertNotFound();
        $this->actingAs($this->budi)->post($this->tugasUrl("/siswa/{$this->ani->id}/komentar"), ['body' => 'Halo'])->assertForbidden();

        $this->assertSame(0, AssignmentComment::count());
    }

    public function test_validasi_komentar(): void
    {
        $this->actingAs($this->ani)->post($this->tugasUrl('/komentar'), ['body' => ''])
            ->assertSessionHasErrors(['body' => 'Tulis komentarnya dulu.']);
        $this->actingAs($this->ani)->post($this->tugasUrl('/komentar'), ['body' => str_repeat('a', 501)])
            ->assertSessionHasErrors(['body' => 'Komentar maksimal 500 karakter.']);

        $this->assertSame(0, AssignmentComment::count());
    }

    public function test_kelas_arsip_hanya_bisa_dibaca(): void
    {
        AssignmentComment::factory()->create(['assignment_id' => $this->tugas->id, 'student_id' => $this->ani->id, 'body' => 'Komentar lama']);
        $this->kelas->update(['archived_at' => now()]);

        $this->actingAs($this->ani)->post($this->tugasUrl('/komentar'), ['body' => 'Halo'])
            ->assertSessionHasErrors(['body' => 'Kelas ini sudah diarsipkan.']);
        $this->actingAs($this->guru)->post($this->tugasUrl("/siswa/{$this->ani->id}/komentar"), ['body' => 'Halo'])->assertForbidden();

        $this->actingAs($this->ani)->get($this->tugasUrl())->assertSee('Komentar lama')->assertDontSee('Kirim Komentar');
        $this->assertSame(1, AssignmentComment::count());
    }

    public function test_tugas_terjadwal_belum_bisa_dikomentari(): void
    {
        $terjadwal = Assignment::factory()->scheduled()->create(['classroom_id' => $this->kelas->id]);

        $this->actingAs($this->ani)->post("/kelas/{$this->kelas->id}/tugas/{$terjadwal->id}/komentar", ['body' => 'Halo'])->assertNotFound();
    }
}
