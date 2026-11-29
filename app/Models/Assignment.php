<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

/**
 * Tugas (FR-16, PB-11). Lampiran guru di tabel attachments.
 * Bisa dijadwalkan terbit (FR-17, PB-21): sebelum publish_at, tugas tersembunyi dari siswa.
 */
#[Fillable(['classroom_id', 'topic_id', 'author_id', 'title', 'instructions', 'publish_at', 'announced_at', 'due_at', 'reminded_at', 'max_score'])]
class Assignment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'publish_at' => 'datetime',
            'announced_at' => 'datetime',
            'due_at' => 'datetime',
            'reminded_at' => 'datetime',
            'max_score' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Assignment $assignment) {
            // Lampiran guru (polymorphic) + file pengumpulan siswa ikut dihapus dari penyimpanan
            $assignment->attachments->each->delete();
            Storage::disk('local')->delete(
                SubmissionFile::whereIn('submission_id', $assignment->submissions()->select('id'))->pluck('path')->all()
            );
        });
    }

    /** Sudah terbit (tidak dijadwalkan, atau waktu terbitnya sudah tiba): boleh dilihat siswa. */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()));
    }

    /** Masih menunggu waktu terbit. */
    public function isScheduled(): bool
    {
        return $this->publish_at !== null && $this->publish_at->isFuture();
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    /** Komentar pribadi semua siswa (FR-22); saring per student_id sebelum ditampilkan. */
    public function comments(): HasMany
    {
        return $this->hasMany(AssignmentComment::class)->oldest();
    }

    /** Sudah ada siswa yang menyerahkan; tugas seperti ini tidak boleh dihapus. */
    public function hasSubmissions(): bool
    {
        return $this->submissions()->whereNotNull('submitted_at')->exists();
    }

    /** Sudah ada pengumpulan atau nilai (termasuk nilai tanpa pengumpulan, mis. tugas lisan): tugas tidak boleh dihapus. */
    public function hasStudentWork(): bool
    {
        return $this->hasSubmissions() || $this->grades()->exists();
    }

    public function isPastDue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast();
    }

    /** Status untuk satu siswa (FR-20). */
    public function statusFor(User $student): AssignmentStatus
    {
        return AssignmentStatus::for(
            $this,
            $this->submissions()->where('student_id', $student->id)->first(),
            $this->grades()->where('student_id', $student->id)->first(),
        );
    }
}
