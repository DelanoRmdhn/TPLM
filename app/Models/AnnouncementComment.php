<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Komentar guru atau siswa di bawah pengumuman (FR-13, PB-20). Guru pengajar bisa menghapusnya.
 */
#[Fillable(['announcement_id', 'author_id', 'body'])]
class AnnouncementComment extends Model
{
    public const MAX_LENGTH = 500;

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
