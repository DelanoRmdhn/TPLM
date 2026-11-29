<?php

namespace App\Models;

use Database\Factories\AssignmentCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Komentar pribadi pada tugas (FR-22, PB-23). student_id = siswa pemilik percakapan;
 * penulisnya siswa itu sendiri atau guru pengajar. Siswa lain tidak bisa membacanya.
 */
#[Fillable(['assignment_id', 'student_id', 'author_id', 'body'])]
class AssignmentComment extends Model
{
    /** @use HasFactory<AssignmentCommentFactory> */
    use HasFactory;

    public const MAX_LENGTH = 500;

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Ditulis siswa pemilik percakapan (bukan guru). */
    public function isFromStudent(): bool
    {
        return $this->author_id === $this->student_id;
    }
}
