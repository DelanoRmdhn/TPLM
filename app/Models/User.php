<?php

namespace App\Models;

use App\Enums\Role;
use App\Services\ClassroomMembership;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'role', 'rombel_id', 'is_active', 'awaiting_approval', 'must_change_password', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Sama dengan default kolom di database, supaya model yang baru dibuat langsung tahu nilainya. */
    protected $attributes = [
        'is_active' => true,
        'awaiting_approval' => false,
        'must_change_password' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'is_active' => 'boolean',
            'awaiting_approval' => 'boolean',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** Rombel siswa. */
    public function rombel(): BelongsTo
    {
        return $this->belongsTo(Rombel::class);
    }

    /** Kelas yang diajar (guru). */
    public function teachingClassrooms(): HasMany
    {
        return $this->hasMany(Classroom::class, 'teacher_id');
    }

    /** Kelas yang diikuti (siswa). */
    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'classroom_members')->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isGuru(): bool
    {
        return $this->role === Role::Guru;
    }

    public function isSiswa(): bool
    {
        return $this->role === Role::Siswa;
    }

    /**
     * Siswa otomatis ikut/keluar kelas sesuai rombelnya: saat akun dibuat (admin, impor, pendaftaran
     * yang disetujui), diaktifkan, atau pindah rombel. Lihat App\Services\ClassroomMembership.
     */
    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->isSiswa() && ($user->wasRecentlyCreated || $user->wasChanged(['rombel_id', 'is_active']))) {
                app(ClassroomMembership::class)->sync($user, $user->wasChanged('rombel_id') ? $user->getOriginal('rombel_id') : null);
            }
        });
    }

    /** Rombel yang dipegang sebagai wali kelas (guru). */
    public function homeroomRombels(): HasMany
    {
        return $this->hasMany(Rombel::class, 'homeroom_teacher_id');
    }

    /** Guru ini wali kelas siswa tersebut. */
    public function isHomeroomTeacherOf(User $student): bool
    {
        return $this->isGuru() && $student->isSiswa() && $student->rombel_id !== null
            && $this->homeroomRombels()->whereKey($student->rombel_id)->exists();
    }

    /** Nama route beranda sesuai peran, dipakai setelah login. */
    public function homeRoute(): string
    {
        return match ($this->role) {
            Role::Admin => 'admin.beranda',
            Role::Guru => 'guru.beranda',
            Role::Siswa => 'siswa.beranda',
        };
    }
}
