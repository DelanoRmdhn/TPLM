<?php

namespace App\Notifications;

use App\Models\Classroom;
use Illuminate\Notifications\Notification;

/** Untuk guru: admin memindahkan sebuah kelas kepadanya. */
class ClassroomAssigned extends Notification
{
    public function __construct(public Classroom $classroom) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => "Kamu sekarang mengajar kelas {$this->classroom->name}",
            'url' => route('kelas.show', $this->classroom, absolute: false),
        ];
    }
}
