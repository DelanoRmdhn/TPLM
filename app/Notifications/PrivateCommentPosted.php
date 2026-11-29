<?php

namespace App\Notifications;

use App\Models\AssignmentComment;
use Illuminate\Notifications\Notification;

/**
 * Komentar pribadi baru pada tugas (FR-22, PB-23):
 * ke guru saat siswa bertanya, ke siswa saat guru membalas. Membuka langsung bagian komentar.
 */
class PrivateCommentPosted extends Notification
{
    public function __construct(public AssignmentComment $comment) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        $assignment = $this->comment->assignment;

        if ($this->comment->isFromStudent()) {
            return [
                'message' => "{$this->comment->author->name} mengirim komentar pribadi di {$assignment->title}",
                'url' => route('kelas.tugas.nilai.edit', [$assignment->classroom_id, $assignment, $this->comment->student_id], absolute: false).'#komentar',
            ];
        }

        return [
            'message' => "{$this->comment->author->name} membalas komentarmu di {$assignment->title}",
            'url' => route('kelas.tugas.show', [$assignment->classroom_id, $assignment], absolute: false).'#komentar',
        ];
    }
}
