<?php

namespace App\Notifications;

use App\Models\Assignment;
use Illuminate\Notifications\Notification;

/** Untuk siswa: guru mengubah tenggat tugas. */
class AssignmentRescheduled extends Notification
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
        $due = $this->assignment->due_at->translatedFormat('l, j F, H.i');

        return [
            'message' => "Tenggat {$this->assignment->title} diubah jadi {$due} WIB",
            'url' => route('kelas.tugas.show', [$this->assignment->classroom_id, $this->assignment], absolute: false),
        ];
    }
}
