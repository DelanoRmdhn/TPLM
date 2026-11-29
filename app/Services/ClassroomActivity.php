<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Classroom;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan aktivitas kelas untuk admin (FR-28, PB-27): jumlah tugas dan tingkat pengumpulan.
 *
 * Tingkat pengumpulan = tugas yang sudah dikerjakan ÷ (tugas yang sudah terbit × siswa aktif kelas).
 * "Dikerjakan" = sudah diserahkan, atau sudah dinilai guru walau tanpa pengumpulan (mis. tugas lisan).
 * Tugas terjadwal yang belum terbit dan siswa nonaktif tidak dihitung.
 */
class ClassroomActivity
{
    /**
     * @param  Collection<int, Classroom>  $classrooms
     * @return Collection<int, object{assignments: int, expected: int, done: int, percent: ?int}> per id kelas
     */
    public function for(Collection $classrooms): Collection
    {
        $classroomIds = $classrooms->modelKeys();

        $assignments = Assignment::query()->published()->whereIn('classroom_id', $classroomIds)->get(['id', 'classroom_id']);
        $assignmentIds = $assignments->modelKeys();

        $members = DB::table('classroom_members')
            ->join('users', 'users.id', '=', 'classroom_members.user_id')
            ->whereIn('classroom_members.classroom_id', $classroomIds)
            ->where('users.is_active', true)
            ->where('users.role', 'siswa')
            ->get(['classroom_members.classroom_id', 'classroom_members.user_id'])
            ->groupBy('classroom_id');

        // Pasangan tugas-siswa yang sudah dikerjakan (diserahkan atau dinilai), dihitung sekali
        $done = DB::table('submissions')->whereIn('assignment_id', $assignmentIds)->whereNotNull('submitted_at')->get(['assignment_id', 'student_id'])
            ->concat(DB::table('grades')->whereIn('assignment_id', $assignmentIds)->get(['assignment_id', 'student_id']))
            ->mapWithKeys(fn ($row) => ["{$row->assignment_id}-{$row->student_id}" => true]);

        return $classrooms->mapWithKeys(function (Classroom $classroom) use ($assignments, $members, $done) {
            $classAssignments = $assignments->where('classroom_id', $classroom->id);
            $students = $members->get($classroom->id, collect())->pluck('user_id');

            $doneCount = 0;
            foreach ($classAssignments as $assignment) {
                foreach ($students as $studentId) {
                    $doneCount += (int) $done->has("{$assignment->id}-{$studentId}");
                }
            }

            $expected = $classAssignments->count() * $students->count();

            return [$classroom->id => (object) [
                'assignments' => $classAssignments->count(),
                'expected' => $expected,
                'done' => $doneCount,
                'percent' => $expected === 0 ? null : (int) round($doneCount / $expected * 100),
            ]];
        });
    }

    /**
     * Gabungan semua kelas, untuk beranda admin.
     *
     * @param  Collection<int, object{assignments: int, expected: int, done: int, percent: ?int}>  $perClass
     * @return object{assignments: int, percent: ?int}
     */
    public static function total(Collection $perClass): object
    {
        $expected = $perClass->sum('expected');

        return (object) [
            'assignments' => $perClass->sum('assignments'),
            'percent' => $expected === 0 ? null : (int) round($perClass->sum('done') / $expected * 100),
        ];
    }
}
