<?php

namespace App\Console\Commands;

use App\Http\Controllers\Guru\AssignmentController;
use App\Models\Assignment;
use App\Models\Classroom;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * PB-21, PB-25: tugas terjadwal yang waktu terbitnya sudah tiba dikabarkan ke siswa ("tugas baru").
 * Tugasnya sendiri sudah terlihat siswa tepat pada publish_at (lihat Assignment::published());
 * perintah ini hanya mengirim notifikasinya, sekali per tugas (announced_at). Dijadwalkan tiap menit.
 */
#[Signature('tugas:terbitkan')]
#[Description('Kirim notifikasi tugas baru untuk tugas terjadwal yang waktu terbitnya sudah tiba')]
class AnnounceScheduledAssignments extends Command
{
    public function handle(): int
    {
        $assignments = Assignment::query()
            ->whereNotNull('publish_at')
            ->where('publish_at', '<=', now())
            ->whereNull('announced_at')
            ->whereIn('classroom_id', Classroom::notArchived()->select('id'))
            ->with('classroom')
            ->get();

        foreach ($assignments as $assignment) {
            AssignmentController::announce($assignment->classroom, $assignment);
        }

        $this->info("{$assignments->count()} tugas terjadwal diterbitkan.");

        return self::SUCCESS;
    }
}
