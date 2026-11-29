<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Jadwal tugas otomatis. Di server perlu satu cron yang menjalankan scheduler tiap menit:
 *   * * * * * cd /path-ke-aplikasi && php artisan schedule:run >> /dev/null 2>&1
 */

// Pengingat H-1 tenggat tugas (lihat App\Console\Commands\SendDueReminders)
Schedule::command('tugas:ingatkan')->hourly()->withoutOverlapping();

// Kabari siswa saat tugas terjadwal sudah terbit (lihat App\Console\Commands\AnnounceScheduledAssignments)
Schedule::command('tugas:terbitkan')->everyMinute()->withoutOverlapping();
