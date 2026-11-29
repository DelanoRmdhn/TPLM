<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\AnnouncementComment;
use App\Models\Classroom;
use App\Models\Rombel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Forum kelas (FR-12, FR-13, PB-19, PB-20): pengumuman guru + komentar guru/siswa.
 */
class ForumTest extends TestCase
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

        $rombel = Rombel::findOrCreateByName('4A');
        $this->guru = User::factory()->create(['role' => Role::Guru, 'name' => 'Bu Siti']);
        $this->ani = User::factory()->create(['role' => Role::Siswa, 'name' => 'Ani', 'rombel_id' => $rombel->id]);
        $this->kelas = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'rombel_id' => $rombel->id, 'name' => 'Matematika 4A']);
        $this->kelas->addRombel($rombel);
    }

    private function pengumuman(array $attrs = []): Announcement
    {
        return Announcement::factory()->create(['classroom_id' => $this->kelas->id, ...$attrs]);
    }

    private function url(string $suffix = ''): string
    {
        return "/kelas/{$this->kelas->id}{$suffix}";
    }

    public function test_guru_membuat_pengumuman_berlampiran_dan_siswa_dikabari(): void
    {
        $this->actingAs($this->guru)->post($this->url('/pengumuman'), [
            'body' => 'Besok bawa penggaris, ya.',
            'files' => [UploadedFile::fake()->createWithContent('jadwal.pdf', "%PDF-1.4\n%%EOF")],
            'links' => 'https://youtu.be/dQw4w9WgXcQ',
        ])->assertRedirect($this->url('/forum'))->assertSessionHas('status', 'Pengumuman terkirim ke semua siswa.');

        $pengumuman = Announcement::sole();
        $this->assertSame($this->guru->id, $pengumuman->author_id);
        $this->assertSame(2, $pengumuman->attachments()->count());

        $notifikasi = $this->ani->notifications()->sole();
        $this->assertSame('Pengumuman baru di Matematika 4A: Besok bawa penggaris, ya.', $notifikasi->data['message']);
        $this->assertSame($this->url("/forum#pengumuman-{$pengumuman->id}"), $notifikasi->data['url']);

        $this->actingAs($this->ani)->get($this->url('/forum'))->assertOk()->assertSee('Besok bawa penggaris, ya.')->assertSee('jadwal.pdf');
    }

    public function test_pengumuman_terbaru_tampil_paling_atas(): void
    {
        $this->pengumuman(['body' => 'Pengumuman lama', 'created_at' => now()->subDay()]);
        $this->pengumuman(['body' => 'Pengumuman baru']);

        $this->actingAs($this->ani)->get($this->url('/forum'))->assertSeeInOrder(['Pengumuman baru', 'Pengumuman lama']);
    }

    public function test_validasi_pengumuman(): void
    {
        $this->actingAs($this->guru)->post($this->url('/pengumuman'), ['body' => ''])
            ->assertSessionHasErrors(['body' => 'Tulis isinya dulu.']);
        $this->actingAs($this->guru)->post($this->url('/pengumuman'), [
            'body' => 'Ada lampiran',
            'files' => [UploadedFile::fake()->create('gambar.svg', 10, 'image/svg+xml')],
        ])->assertSessionHasErrors(['files.0' => 'File harus PDF, JPG, PNG, atau DOCX.']);

        $this->assertSame(0, Announcement::count());
    }

    public function test_siswa_berkomentar_dan_validasinya(): void
    {
        $pengumuman = $this->pengumuman();
        $komentarUrl = $this->url("/pengumuman/{$pengumuman->id}/komentar");

        $this->actingAs($this->ani)->from($this->url('/forum'))->post($komentarUrl, ['comment' => 'Baik, Bu.'])
            ->assertRedirect(url($this->url('/forum'))."#pengumuman-{$pengumuman->id}")
            ->assertSessionHas('status', 'Komentar terkirim.');
        $this->assertSame([$this->ani->id, 'Baik, Bu.'], [AnnouncementComment::sole()->author_id, AnnouncementComment::sole()->body]);

        $this->actingAs($this->ani)->post($komentarUrl, ['comment' => ''])->assertSessionHasErrors(['comment' => 'Tulis isinya dulu.']);
        $this->actingAs($this->ani)->post($komentarUrl, ['comment' => str_repeat('a', 501)])
            ->assertSessionHasErrors(['comment' => 'Komentar maksimal 500 karakter.']);
        $this->assertSame(1, AnnouncementComment::count());
    }

    public function test_guru_mematikan_dan_menyalakan_komentar(): void
    {
        $pengumuman = $this->pengumuman();
        $toggle = $this->url("/pengumuman/{$pengumuman->id}/komentar-aktif");

        $this->actingAs($this->guru)->post($toggle)->assertSessionHas('status', 'Komentar dimatikan.');
        $this->assertFalse($pengumuman->fresh()->comments_enabled);

        $this->actingAs($this->ani)->post($this->url("/pengumuman/{$pengumuman->id}/komentar"), ['comment' => 'Halo'])
            ->assertSessionHasErrors(['comment' => 'Komentar dimatikan oleh guru.']);
        $this->actingAs($this->ani)->get($this->url('/forum'))->assertSee('Komentar dimatikan oleh guru.')->assertDontSee('Tulis komentar...');

        $this->actingAs($this->guru)->post($toggle)->assertSessionHas('status', 'Komentar dinyalakan.');
        $this->assertTrue($pengumuman->fresh()->comments_enabled);
        $this->assertSame(0, AnnouncementComment::count());
    }

    public function test_guru_menghapus_komentar(): void
    {
        $pengumuman = $this->pengumuman();
        $komentar = $pengumuman->comments()->create(['author_id' => $this->ani->id, 'body' => 'Komentar iseng']);

        $this->actingAs($this->guru)->delete($this->url("/pengumuman/{$pengumuman->id}/komentar/{$komentar->id}"))
            ->assertSessionHas('status', 'Komentar dihapus.');

        $this->assertModelMissing($komentar);
    }

    public function test_guru_mengubah_dan_menghapus_pengumuman_beserta_lampirannya(): void
    {
        $this->actingAs($this->guru)->post($this->url('/pengumuman'), [
            'body' => 'Versi awal',
            'files' => [UploadedFile::fake()->image('poster.png')],
        ]);
        $pengumuman = Announcement::sole();
        $lampiran = $pengumuman->attachments()->sole();

        $this->actingAs($this->guru)->get($this->url("/pengumuman/{$pengumuman->id}/ubah"))->assertOk()->assertSee('Versi awal');
        $this->actingAs($this->guru)->put($this->url("/pengumuman/{$pengumuman->id}"), [
            'body' => 'Versi perbaikan',
            'remove_attachments' => [$lampiran->id],
        ])->assertSessionHas('status', 'Pengumuman berhasil diubah.');

        $this->assertSame('Versi perbaikan', $pengumuman->fresh()->body);
        Storage::disk('local')->assertMissing($lampiran->path);

        $pengumuman->comments()->create(['author_id' => $this->ani->id, 'body' => 'Komentar']);
        $this->actingAs($this->guru)->delete($this->url("/pengumuman/{$pengumuman->id}"))
            ->assertRedirect($this->url('/forum'))->assertSessionHas('status', 'Pengumuman dihapus.');
        $this->assertSame(0, Announcement::count());
        $this->assertSame(0, AnnouncementComment::count());
    }

    public function test_siswa_tidak_bisa_mengelola_pengumuman(): void
    {
        $pengumuman = $this->pengumuman();
        $komentar = $pengumuman->comments()->create(['author_id' => $this->ani->id, 'body' => 'Komentar']);

        $this->actingAs($this->ani)->post($this->url('/pengumuman'), ['body' => 'Dari siswa'])->assertForbidden();
        $this->actingAs($this->ani)->get($this->url("/pengumuman/{$pengumuman->id}/ubah"))->assertForbidden();
        $this->actingAs($this->ani)->delete($this->url("/pengumuman/{$pengumuman->id}"))->assertForbidden();
        $this->actingAs($this->ani)->post($this->url("/pengumuman/{$pengumuman->id}/komentar-aktif"))->assertForbidden();
        $this->actingAs($this->ani)->delete($this->url("/pengumuman/{$pengumuman->id}/komentar/{$komentar->id}"))->assertForbidden();

        $this->assertSame(1, Announcement::count());
        $this->assertModelExists($komentar);
    }

    public function test_forum_hanya_untuk_anggota_dan_guru_kelas(): void
    {
        $pengumuman = $this->pengumuman(['body' => 'Rahasia kelas']);
        $siswaLain = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => Rombel::findOrCreateByName('4B')->id]);
        $guruLain = User::factory()->create(['role' => Role::Guru]);
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($siswaLain)->get($this->url('/forum'))->assertForbidden();
        $this->actingAs($admin)->get($this->url('/forum'))->assertForbidden();
        $this->actingAs($siswaLain)->post($this->url("/pengumuman/{$pengumuman->id}/komentar"), ['comment' => 'Halo'])->assertForbidden();
        $this->actingAs($guruLain)->post($this->url('/pengumuman'), ['body' => 'Bukan kelasku'])->assertForbidden();

        // Pengumuman kelas lain tidak bisa diakses lewat alamat kelas ini
        $kelasLain = Classroom::factory()->create(['teacher_id' => $this->guru->id]);
        $punyaKelasLain = Announcement::factory()->create(['classroom_id' => $kelasLain->id]);
        $this->actingAs($this->guru)->delete($this->url("/pengumuman/{$punyaKelasLain->id}"))->assertNotFound();
        $this->assertModelExists($punyaKelasLain);
    }

    public function test_forum_kelas_arsip_hanya_bisa_dibaca(): void
    {
        $pengumuman = $this->pengumuman(['body' => 'Pengumuman lama']);
        $this->kelas->update(['archived_at' => now()]);

        $this->actingAs($this->guru)->post($this->url('/pengumuman'), ['body' => 'Baru'])->assertForbidden();
        $this->actingAs($this->ani)->post($this->url("/pengumuman/{$pengumuman->id}/komentar"), ['comment' => 'Halo'])
            ->assertSessionHasErrors(['comment' => 'Kelas ini sudah diarsipkan.']);

        $this->actingAs($this->ani)->get($this->url('/forum'))
            ->assertOk()->assertSee('Pengumuman lama')->assertSee('Forum hanya bisa dibaca.')->assertDontSee('Tulis komentar...');
    }
}
