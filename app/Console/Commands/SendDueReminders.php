<?php

namespace App\Console\Commands;

use App\Models\Assignment;
use App\Models\Classroom;
use App\Notifications\AssignmentDueSoon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Pengingat H-1: tugas yang tenggatnya kurang dari 24 jam lagi, untuk siswa aktif yang belum mengumpulkan.
 * Tiap tugas hanya diingatkan sekali (assignments.reminded_at). Dijadwalkan tiap jam di routes/console.php.
 */
#[Signature('tugas:ingatkan')]
#[Description('Kirim pengingat ke siswa untuk tugas yang tenggatnya kurang dari 24 jam lagi')]
class SendDueReminders extends Command
{
    public function handle(): int
    {
        $assignments = Assignment::query()
            ->published()
            ->whereNull('reminded_at')
            ->whereBetween('due_at', [now(), now()->addDay()])
            ->whereIn('classroom_id', Classroom::notArchived()->select('id'))
            ->with('classroom')
            ->get();

        $sent = 0;
        foreach ($assignments as $assignment) {
            $students = $assignment->classroom->activeStudents()
                ->whereNotIn('users.id', $assignment->submissions()->whereNotNull('submitted_at')->select('student_id'))
                ->get();

            Notification::send($students, new AssignmentDueSoon($assignment));
            $assignment->update(['reminded_at' => now()]);
            $sent += $students->count();
        }

        $this->info("{$assignments->count()} tugas, {$sent} pengingat terkirim.");

        return self::SUCCESS;
    }
}
