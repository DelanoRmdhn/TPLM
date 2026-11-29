<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Wali kelas: mereset kata sandi siswa rombelnya yang lupa (PB-04) tanpa harus lewat admin.
 * Wali kelas ditetapkan admin di menu Rombel.
 */
class HomeroomController extends Controller
{
    public function index(Request $request): View
    {
        $rombels = $request->user()->homeroomRombels()
            ->with(['students' => fn ($q) => $q->where('role', 'siswa')->orderBy('name')])
            ->orderBy('name')
            ->get();

        return view('guru.wali', ['rombels' => $rombels]);
    }

    public function resetPassword(Request $request, User $student): RedirectResponse
    {
        $this->authorizeStudent($request, $student);

        $password = TemporaryPassword::assignTo($student);

        return back()->with('temporary_password', [
            'title' => 'Kata sandi berhasil direset',
            'name' => $student->name,
            'username' => $student->username,
            'password' => $password,
        ]);
    }

    private function authorizeStudent(Request $request, User $student): void
    {
        abort_unless($request->user()->isHomeroomTeacherOf($student), 403);
    }
}
