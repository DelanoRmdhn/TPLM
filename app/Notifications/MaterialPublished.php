<?php

namespace App\Notifications;

use App\Models\Material;
use Illuminate\Notifications\Notification;

/** Untuk siswa: guru membagikan materi baru di kelasnya. */
class MaterialPublished extends Notification
{
    public function __construct(public Material $material) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        $classroom = $this->material->classroom;

        return [
            'message' => "Materi baru di {$classroom->name}: {$this->material->title}",
            'url' => route('kelas.materi.show', [$classroom, $this->material], absolute: false),
        ];
    }
}
