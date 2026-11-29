<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\RegistrationSetting;
use App\Models\User;
use App\Services\ClassroomActivity;
use Illuminate\View\View;

/**
 * Beranda admin: ringkasan jumlah akun dan kelas, aktivitas pengumpulan tugas (PB-27), guru yang menunggu diaktifkan,
 * status pendaftaran, dan menu ke halaman kelola.
 */
class DashboardController extends Controller
{
    public function __invoke(ClassroomActivity $activity): View
    {
        $accounts = User::query()
            ->whereIn('role', [Role::Guru->value, Role::Siswa->value])
            ->selectRaw('role, is_active, count(*) as total')
            ->groupBy('role', 'is_active')
            ->get();

        $count = fn (Role $role, bool $active) => (int) $accounts
            ->first(fn ($row) => $row->role === $role && (bool) $row->is_active === $active)?->total;

        return view('admin.beranda', [
            'activeStudents' => $count(Role::Siswa, true),
            'activeTeachers' => $count(Role::Guru, true),
            // Pendaftaran mandiri (guru & siswa) yang belum disetujui; akun yang sengaja dinonaktifkan tidak dihitung
            'pendingAccounts' => User::where('awaiting_approval', true)->whereIn('role', [Role::Guru->value, Role::Siswa->value])->count(),
            'activeClassrooms' => Classroom::notArchived()->count(),
            'archivedClassrooms' => Classroom::whereNotNull('archived_at')->count(),
            'registrationOpen' => RegistrationSetting::current()->is_open,
            // PB-27: gabungan aktivitas semua kelas berjalan
            'activity' => ClassroomActivity::total($activity->for(Classroom::notArchived()->get(['id']))),
        ]);
    }
}
