<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\RegistrationSetting;
use App\Models\Rombel;
use App\Models\User;
use App\Notifications\AssignmentPublished;
use App\Notifications\GradePublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationTest extends TestCase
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
        $this->kelas = Classroom::factory()->create(['teacher_id' => $this->guru->id, 'name' => 'Matematika 4A', 'rombel_id' => $rombel->id]);
        $this->kelas->addRombel($rombel);
    }

    /** @return list<string> */
    private function messages(User $user): array
    {
        return $user->notifications()->get()->pluck('data.message')->all();
    }

    // ---------- Pemicu ----------

    public function test_tugas_baru_dikirim_ke_siswa_aktif_di_kelas(): void
    {
        $nonaktif = User::factory()->create(['role' => Role::Siswa, 'is_active' => false]);
        $this->kelas->students()->attach($nonaktif);

        $this->actingAs($this->guru)->post("/kelas/{$this->kelas->id}/tugas", [
            'title' => 'Latihan Pecahan',
            'due_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'max_score' => 100,
        ])->assertRedirect();

        $tugas = Assignment::first();
        $this->assertSame(['Tugas baru: Latihan Pecahan (Matematika)'], $this->messages($this->ani));
        $this->assertSame(route('kelas.tugas.show', [$this->kelas, $tugas], absolute: false), $this->ani->notifications()->first()->data['url']);
        $this->assertSame(0, $nonaktif->notifications()->count());
        $this->assertSame(0, $this->guru->notifications()->count());
    }

    public function test_pengumpulan_dikirim_ke_guru_pengajar(): void
    {
        $tugas = Assignment::factory()->pastDue()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan 1']);

        $this->actingAs($this->ani)->post("/kelas/{$this->kelas->id}/tugas/{$tugas->id}/kumpul", [
            'files' => [UploadedFile::fake()->image('a.jpg')],
        ]);

        $this->assertSame(['Ani menyerahkan Latihan 1 (terlambat)'], $this->messages($this->guru));
        $this->assertSame(
            route('kelas.tugas.nilai.edit', [$this->kelas, $tugas, $this->ani], absolute: false),
            $this->guru->notifications()->first()->data['url'],
        );
    }

    public function test_nilai_dikirim_ke_siswa_saat_dinilai_dan_saat_diubah(): void
    {
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan 1', 'max_score' => 50]);
        $url = "/kelas/{$this->kelas->id}/tugas/{$tugas->id}/siswa/{$this->ani->id}";

        $this->actingAs($this->guru)->put($url, ['score' => 40]);
        $this->actingAs($this->guru)->put($url, ['score' => 40]); // tanpa perubahan: tidak dikirim lagi
        $this->actingAs($this->guru)->put($url, ['score' => 45]);

        $this->assertEqualsCanonicalizing(
            ['Nilai keluar: Latihan 1, nilai 40/50', 'Nilai diperbarui: Latihan 1, nilai 45/50'],
            $this->messages($this->ani),
        );
        $this->assertSame(2, $this->ani->notifications()->where('type', GradePublished::class)->count());
    }

    public function test_guru_mendaftar_dikirim_ke_admin_aktif(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $adminNonaktif = User::factory()->create(['role' => Role::Admin, 'is_active' => false]);
        RegistrationSetting::current()->update(['is_open' => true]);

        $this->post('/daftar', [
            'role' => 'guru',
            'name' => 'Pak Joko',
            'username' => 'pakjoko',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/daftar/berhasil');

        $this->assertSame(['Pak Joko mendaftar sebagai guru dan menunggu diaktifkan'], $this->messages($admin));
        $this->assertSame(0, $adminNonaktif->notifications()->count());

        // Siswa yang mendaftar langsung aktif; admin & wali kelas rombelnya tetap diberi tahu
        $wali = User::factory()->create(['role' => Role::Guru, 'name' => 'Bu Wali']);
        Rombel::findOrCreateByName('4A')->update(['homeroom_teacher_id' => $wali->id]);
        $this->post('/daftar', [
            'role' => 'siswa',
            'name' => 'Citra',
            'username' => '0012345609',
            'rombel_id' => Rombel::findOrCreateByName('4A')->id,
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);
        $this->assertSame(2, $admin->notifications()->count());
        $this->assertSame(['Citra mendaftar sendiri sebagai siswa kelas 4A'], $this->messages($wali));
        $this->assertSame(route('guru.wali', absolute: false), $wali->notifications()->first()->data['url']);
    }

    // ---------- Halaman Notifikasi ----------

    public function test_halaman_notifikasi_dan_jumlah_belum_dibaca(): void
    {
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan 1']);
        $this->ani->notify(new AssignmentPublished($tugas));

        $this->actingAs($this->ani)->get('/siswa/beranda')
            ->assertSee(route('notifikasi.index'), false)
            ->assertSee('1<span class="sr-only"> belum dibaca</span>', false);

        $this->actingAs($this->ani)->get('/notifikasi')
            ->assertOk()
            ->assertSee('Tugas baru: Latihan 1 (Matematika)')
            ->assertSee('(belum dibaca)')
            ->assertSee('Tandai semua dibaca');
    }

    public function test_buka_notifikasi_menandai_dibaca_dan_menuju_halamannya(): void
    {
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id]);
        $this->ani->notify(new AssignmentPublished($tugas));
        $notification = $this->ani->notifications()->first();

        $this->actingAs($this->ani)->post("/notifikasi/{$notification->id}/baca")
            ->assertRedirect(route('kelas.tugas.show', [$this->kelas, $tugas]));

        $this->assertTrue($notification->fresh()->read());
    }

    public function test_tidak_bisa_membuka_notifikasi_milik_orang_lain(): void
    {
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id]);
        $this->ani->notify(new AssignmentPublished($tugas));
        $notification = $this->ani->notifications()->first();

        $this->actingAs($this->guru)->post("/notifikasi/{$notification->id}/baca")->assertNotFound();
        $this->actingAs($this->guru)->get('/notifikasi')->assertDontSee($tugas->title);

        $this->assertTrue($notification->fresh()->unread());
    }

    public function test_tandai_semua_dibaca_hanya_milik_sendiri(): void
    {
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id]);
        $budi = User::factory()->create(['role' => Role::Siswa]);
        $this->ani->notify(new AssignmentPublished($tugas));
        $this->ani->notify(new AssignmentPublished($tugas));
        $budi->notify(new AssignmentPublished($tugas));

        $this->actingAs($this->ani)->post('/notifikasi/baca-semua')
            ->assertSessionHas('status', 'Semua notifikasi ditandai sudah dibaca.');

        $this->assertSame(0, $this->ani->unreadNotifications()->count());
        $this->assertSame(1, $budi->unreadNotifications()->count());
    }

    /**
     * Regresi SQA (bug dilaporkan): klik notifikasi malah diminta login.
     * URL notifikasi dulu disimpan absolut (mis. http://localhost:8000/...). Kalau aplikasi dibuka lewat
     * host lain (http://127.0.0.1:8000), klik notifikasi pindah host, cookie sesi tidak terbawa = harus login.
     */
    public function test_buka_notifikasi_tetap_di_host_yang_sedang_dipakai(): void
    {
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id]);
        $lama = $this->ani->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => AssignmentPublished::class,
            'data' => ['message' => 'Tugas baru', 'url' => "http://localhost:8000/kelas/{$this->kelas->id}/tugas/{$tugas->id}"],
        ]);

        $this->actingAs($this->ani)->post("http://127.0.0.1:8000/notifikasi/{$lama->id}/baca")
            ->assertRedirect("http://127.0.0.1:8000/kelas/{$this->kelas->id}/tugas/{$tugas->id}");

        // URL di luar aplikasi tidak diikuti (bukan open redirect): hanya path-nya yang dipakai
        $aneh = $this->ani->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => AssignmentPublished::class,
            'data' => ['message' => 'Aneh', 'url' => 'https://situs-lain.test/siswa/tugas'],
        ]);
        $this->actingAs($this->ani)->post("http://127.0.0.1:8000/notifikasi/{$aneh->id}/baca")
            ->assertRedirect('http://127.0.0.1:8000/siswa/tugas');

        // Notifikasi baru menyimpan alamat relatif, tidak terikat host
        $this->ani->notify(new AssignmentPublished($tugas));
        $this->assertSame("/kelas/{$this->kelas->id}/tugas/{$tugas->id}", $this->ani->notifications()->where('data', 'like', '%'.$tugas->title.'%')->latest()->first()->data['url']);
    }

    public function test_notifikasi_butuh_login(): void
    {
        $this->get('/notifikasi')->assertRedirect('/login');
    }

    // ---------- Notifikasi tambahan ----------

    public function test_tenggat_diubah_dikirim_ke_siswa_yang_belum_mengumpulkan(): void
    {
        $budi = User::factory()->create(['role' => Role::Siswa, 'name' => 'Budi', 'rombel_id' => $this->ani->rombel_id]);
        $tugas = Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan 1', 'due_at' => now()->addDays(2)->setTime(23, 59)]);
        $tugas->submissions()->create(['student_id' => $budi->id, 'submitted_at' => now()]);
        $payload = ['title' => 'Latihan 1', 'max_score' => 100];

        // Hanya ganti judul/isi: tidak ada kabar
        $this->actingAs($this->guru)->put("/kelas/{$this->kelas->id}/tugas/{$tugas->id}", [...$payload, 'due_at' => $tugas->due_at->format('Y-m-d\TH:i')]);
        $this->assertSame(0, $this->ani->notifications()->count());

        $newDue = now()->addDays(5)->setTime(10, 0);
        $this->actingAs($this->guru)->put("/kelas/{$this->kelas->id}/tugas/{$tugas->id}", [...$payload, 'due_at' => $newDue->format('Y-m-d\TH:i')]);

        $this->assertSame(['Tenggat Latihan 1 diubah jadi '.$newDue->translatedFormat('l, j F, H.i').' WIB'], $this->messages($this->ani));
        $this->assertSame(0, $budi->notifications()->count(), 'Yang sudah mengumpulkan tidak perlu dikabari');
    }

    public function test_materi_baru_dikirim_ke_siswa(): void
    {
        $this->actingAs($this->guru)->post("/kelas/{$this->kelas->id}/materi", [
            'title' => 'Mengenal Pecahan',
            'links' => 'https://youtu.be/dQw4w9WgXcQ',
        ]);

        $this->assertSame(['Materi baru di Matematika 4A: Mengenal Pecahan'], $this->messages($this->ani));
    }

    public function test_kelas_dipindah_admin_dikirim_ke_guru_baru(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $baru = User::factory()->create(['role' => Role::Guru]);

        $this->actingAs($admin)->put("/admin/kelas/{$this->kelas->id}/guru", ['teacher_id' => $baru->id]);

        $this->assertSame(['Kamu sekarang mengajar kelas Matematika 4A'], $this->messages($baru));
        $this->assertSame(route('kelas.show', $this->kelas, absolute: false), $baru->notifications()->first()->data['url']);
    }

    /** PB-25, FR-27: tenggat dekat (kurang dari 24 jam) hanya untuk yang belum menyerahkan, sekali per tugas. */
    public function test_pengingat_tenggat_dekat_sekali_untuk_yang_belum_mengumpulkan(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 10:00'));
        $budi = User::factory()->create(['role' => Role::Siswa, 'rombel_id' => $this->ani->rombel_id]);
        $besok = Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan Besok', 'due_at' => now()->addHours(20)]);
        Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Latihan Sore', 'due_at' => now()->setTime(16, 0)]);
        Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Masih Lama', 'due_at' => now()->addDays(4)]);
        Assignment::factory()->create(['classroom_id' => $this->kelas->id, 'title' => 'Sudah Lewat', 'due_at' => now()->subHour()]);
        $besok->submissions()->create(['student_id' => $budi->id, 'submitted_at' => now()]);

        $this->artisan('tugas:ingatkan')->assertSuccessful();

        $pesan = $this->messages($this->ani);
        sort($pesan);
        $this->assertSame([
            'Besok tenggat: Latihan Besok (Matematika), jam 06.00 WIB',
            'Hari ini tenggat: Latihan Sore (Matematika), jam 16.00 WIB',
        ], $pesan);
        $this->assertSame(['Hari ini tenggat: Latihan Sore (Matematika), jam 16.00 WIB'], $this->messages($budi));
        $this->assertNotNull($besok->fresh()->reminded_at);

        // Dijalankan lagi (tiap jam): tidak dobel
        $this->artisan('tugas:ingatkan')->assertSuccessful();
        $this->assertCount(2, $this->messages($this->ani));
    }
}
