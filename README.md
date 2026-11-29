# LMS SDN 002 Karangmulya

LMS berbasis web dan PWA untuk SDN 002 Karangmulya. Guru membagikan materi, memberi tugas, dan menilai;
siswa mengumpulkan tugas langsung dari HP. Dibuat dengan Laravel (Blade + Tailwind CSS).

## Menjalankan di komputer (development)

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed   # isi data contoh sekolah (lihat database/seeders/DemoSchoolSeeder.php)
composer dev                 # server, queue, Vite, dan scheduler sekaligus
```

Akun contoh (kata sandi `password`): admin `admin`, guru `198701012010011001`, siswa `0012345601`.

## Tugas otomatis (scheduler)

Dua perintah berjalan lewat scheduler Laravel (`routes/console.php`):

| Perintah | Jadwal | Fungsi |
| --- | --- | --- |
| `php artisan tugas:terbitkan` | tiap menit | Mengabari siswa saat tugas terjadwal sudah terbit |
| `php artisan tugas:ingatkan` | tiap jam | Mengingatkan siswa yang belum mengumpulkan, kurang dari 24 jam sebelum tenggat |

- **Lokal:** `composer dev` sudah ikut menjalankan `php artisan schedule:work`. Kalau server dijalankan
  dengan cara lain, jalankan `php artisan schedule:work` di terminal terpisah.
- **Hosting:** tambahkan satu cron yang berjalan tiap menit:

  ```
  * * * * * cd /path-ke-aplikasi && php artisan schedule:run >> /dev/null 2>&1
  ```

Tanpa scheduler, tugas terjadwal tetap muncul tepat waktu, tetapi notifikasi "tugas baru" untuk tugas
terjadwal dan pengingat tenggat tidak terkirim.

## Tes

```bash
php artisan test --compact
```
