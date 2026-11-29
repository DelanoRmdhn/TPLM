<?php

namespace App\Notifications;

use App\Models\Assignment;
use Illuminate\Notifications\Notification;

/** Untuk siswa: guru menerbitkan tugas baru di kelasnya. */
class AssignmentPublished extends Notification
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
        $classroom = $this->assignment->classroom;

        // Spek S3: "Tugas baru: [judul] ([mapel])"
        return [
            'message' => "Tugas baru: {$this->assignment->title} ({$classroom->subject->name})",
            'url' => route('kelas.tugas.show', [$classroom, $this->assignment], absolute: false),
        ];
    }
}
