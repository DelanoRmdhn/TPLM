<?php

namespace App\Notifications;

use App\Models\Announcement;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Untuk siswa: guru membuat pengumuman baru di forum kelas (PB-19). */
class AnnouncementPosted extends Notification
{
    public function __construct(public Announcement $announcement) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        $classroom = $this->announcement->classroom;

        return [
            'message' => "Pengumuman baru di {$classroom->name}: ".Str::limit(Str::squish($this->announcement->body), 60),
            'url' => route('kelas.forum', $classroom, absolute: false).'#pengumuman-'.$this->announcement->id,
        ];
    }
}
