<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * PB-28 (FR-09): siswa bergabung ke kelas dengan kode 6 karakter dari guru.
 * Kode yang dimatikan guru atau milik kelas arsip dianggap tidak ditemukan.
 */
class JoinClassroomController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $code = Classroom::normalizeJoinCode($request->input('code'));

        if ($code === '') {
            throw ValidationException::withMessages(['code' => 'Isi kode kelas dulu.']);
        }

        $classroom = Classroom::notArchived()->where('join_code', $code)->first();
        if ($classroom === null) {
            throw ValidationException::withMessages(['code' => 'Kode kelas tidak ditemukan. Cek lagi ke guru.']);
        }

        $student = $request->user();
        if ($classroom->hasStudent($student)) {
            return redirect()->route('kelas.show', $classroom)->with('status', 'Kamu sudah ada di kelas ini.');
        }

        $classroom->students()->attach($student->id);

        return redirect()->route('kelas.show', $classroom)
            ->with('celebrate', true)
            ->with('status', "Kamu bergabung ke kelas {$classroom->name}.");
    }
}
