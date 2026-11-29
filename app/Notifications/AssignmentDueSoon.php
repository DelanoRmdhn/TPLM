<?php

namespace App\Notifications;

use App\Models\Assignment;
use Illuminate\Notifications\Notification;

/** Untuk siswa: pengingat H-1, tugas belum dikumpulkan dan tenggatnya kurang dari sehari lagi. */
class AssignmentDueSoon extends Notification
{
    public function __construct(public Assignment $assignment) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        $due = $this->assignment->due_at;
        $when = $due->isToday() ? 'Hari ini' : 'Besok';
        $subject = $this->assignment->classroom->subject->name;

        // Spek S3: "Besok tenggat: [judul]", ditambah mapel dan jamnya supaya jelas
        return [
            'message' => "{$when} tenggat: {$this->assignment->title} ({$subject}), jam {$due->format('H.i')} WIB",
            'url' => route('kelas.tugas.show', [$this->assignment->classroom_id, $this->assignment], absolute: false),
        ];
    }
}
