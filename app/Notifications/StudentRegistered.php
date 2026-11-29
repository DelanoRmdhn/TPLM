<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/** Untuk wali kelas & admin: siswa mendaftar sendiri (akunnya langsung aktif). */
class StudentRegistered extends Notification
{
    public function __construct(public User $student) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message: string, url: string} */
    public function toArray(object $notifiable): array
    {
        $rombel = $this->student->rombel?->name;

        return [
            'message' => "{$this->student->name} mendaftar sendiri sebagai siswa".($rombel ? " kelas {$rombel}" : ''),
            'url' => $notifiable instanceof User && $notifiable->isAdmin()
                ? route('admin.akun.index', ['peran' => 'siswa', 'q' => $this->student->username], absolute: false)
                : route('guru.wali', absolute: false),
        ];
    }
}
