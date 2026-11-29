<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Pengumuman di forum kelas (FR-12, PB-19). Lampirannya di tabel attachments (aturan sama dengan materi).
 * Komentar guru & siswa (FR-13, PB-20) bisa dimatikan guru lewat comments_enabled.
 */
#[Fillable(['classroom_id', 'author_id', 'body', 'comments_enabled'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    public const MAX_LENGTH = 5000;

    protected function casts(): array
    {
        return ['comments_enabled' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Lampiran (dan file fisiknya) ikut terhapus; komentar terhapus lewat foreign key
        static::deleting(fn (Announcement $announcement) => $announcement->attachments->each->delete());
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Komentar urut dari yang paling lama, seperti percakapan. */
    public function comments(): HasMany
    {
        return $this->hasMany(AnnouncementComment::class)->oldest();
    }
}
