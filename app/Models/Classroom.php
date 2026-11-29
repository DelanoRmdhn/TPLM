<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kelas: satu mapel untuk satu rombel per tahun ajaran (FR-07).
 * join_code: kode 6 karakter untuk gabung kelas (FR-09, PB-28); kosong = dimatikan guru.
 */
#[Fillable(['teacher_id', 'name', 'subject_id', 'rombel_id', 'academic_year', 'join_code', 'archived_at'])]
class Classroom extends Model
{
    use HasFactory;

    /** Huruf besar & angka tanpa yang mudah tertukar (0/O, 1/I/L), supaya anak tidak salah ketik. */
    public const JOIN_CODE_CHARACTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const JOIN_CODE_LENGTH = 6;

    protected static function booted(): void
    {
        // Kode kelas dibuat otomatis saat kelas dibuat
        static::creating(function (Classroom $classroom) {
            $classroom->join_code ??= self::generateJoinCode();
        });
    }

    /** Kode baru yang belum dipakai kelas lain. */
    public static function generateJoinCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::JOIN_CODE_LENGTH; $i++) {
                $code .= self::JOIN_CODE_CHARACTERS[random_int(0, strlen(self::JOIN_CODE_CHARACTERS) - 1)];
            }
        } while (self::where('join_code', $code)->exists());

        return $code;
    }

    /** Ketikan siswa dirapikan: huruf besar, tanpa spasi atau strip ("abc-123" jadi "ABC123"). */
    public static function normalizeJoinCode(?string $input): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $input));
    }

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    /** Mata pelajaran kelas (dikelola admin). */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** Kelas yang masih berjalan (belum diarsipkan). */
    #[Scope]
    protected function notArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** Sudah ada tugas yang diserahkan siswa atau sudah dinilai: kelas tidak boleh dihapus, cukup diarsipkan. */
    public function hasStudentWork(): bool
    {
        $assignmentIds = $this->assignments()->select('id');

        return Submission::whereIn('assignment_id', $assignmentIds)->whereNotNull('submitted_at')->exists()
            || Grade::whereIn('assignment_id', $assignmentIds)->exists();
    }

    /** Guru pembuat kelas. */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /** Rombel utama kelas (dipilih saat membuat kelas). */
    public function rombel(): BelongsTo
    {
        return $this->belongsTo(Rombel::class);
    }

    /** Anggota kelas: siswa. */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'classroom_members')->withTimestamps();
    }

    /** Siswa anggota yang akunnya masih aktif (yang nonaktif tidak dihitung di pengumpulan & rekap). */
    public function activeStudents(): BelongsToMany
    {
        return $this->students()->where('users.is_active', true);
    }

    /** Topik/bab, sesuai urutan. */
    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class)->orderBy('position')->orderBy('id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** Forum kelas (PB-19): pengumuman terbaru di atas. */
    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class)->latest()->latest('id');
    }

    public function isTaughtBy(User $user): bool
    {
        return $this->teacher_id === $user->id;
    }

    public function hasStudent(User $user): bool
    {
        return $this->students()->whereKey($user->id)->exists();
    }

    /**
     * PB-07: masukkan semua siswa aktif dari satu rombel sekaligus.
     * Siswa yang sudah ada tidak dobel. Hasil: jumlah siswa yang baru masuk.
     */
    public function addRombel(Rombel $rombel): int
    {
        $ids = $rombel->students()
            ->where('role', 'siswa')
            ->where('is_active', true)
            ->pluck('id');

        return count($this->students()->syncWithoutDetaching($ids)['attached']);
    }

    /** Pilihan tahun ajaran: tahun ajaran berjalan (mulai Juli) dan berikutnya. */
    public static function academicYearOptions(): array
    {
        $start = now()->month >= 7 ? now()->year : now()->year - 1;

        return [$start.'/'.($start + 1), ($start + 1).'/'.($start + 2)];
    }
}
