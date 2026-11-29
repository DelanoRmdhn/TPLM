<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatus;
use App\Models\Assignment;
use App\Models\Classroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Buka tugas: guru → M06 pengumpulan & penilaian, siswa → M05 detail & kumpul.
 */
class AssignmentController extends Controller
{
    public function show(Request $request, Classroom $classroom, Assignment $assignment): View
    {
        Gate::authorize('view', $classroom);
        // PB-21: tugas terjadwal belum ada bagi siswa, termasuk lewat URL langsung
        abort_if($assignment->isScheduled() && ! Gate::allows('own', $classroom), 404);

        $assignment->load(['attachments', 'topic']);

        return Gate::allows('own', $classroom)
            ? $this->forTeacher($classroom, $assignment)
            : $this->forStudent($request, $classroom, $assignment);
    }

    /** M06, FR-21, PB-14: siapa sudah & belum mengumpulkan, beserta jumlahnya. */
    private function forTeacher(Classroom $classroom, Assignment $assignment): View
    {
        $submissions = $assignment->submissions()->whereNotNull('submitted_at')->get()->keyBy('student_id');
        $grades = $assignment->grades()->get()->keyBy('student_id');
        // PB-23: percakapan yang komentar terakhirnya dari siswa = belum dibalas guru
        $unanswered = $assignment->comments()->get(['student_id', 'author_id'])
            ->groupBy('student_id')
            ->filter(fn ($thread) => $thread->last()->isFromStudent())
            ->keys();

        $rows = $classroom->activeStudents()->orderBy('name')->get()->map(function ($student) use ($assignment, $submissions, $grades, $unanswered) {
            $submission = $submissions->get($student->id);
            $submission?->setRelation('assignment', $assignment);
            $grade = $grades->get($student->id);

            return (object) [
                'student' => $student,
                'submission' => $submission,
                'grade' => $grade,
                'status' => AssignmentStatus::for($assignment, $submission, $grade),
                'newComment' => $unanswered->contains($student->id),
            ];
        });

        [$sudah, $belum] = $rows->partition(fn ($row) => $row->submission !== null || $row->grade !== null);

        return view('tugas.pengumpulan', [
            'classroom' => $classroom,
            'assignment' => $assignment,
            'sudah' => $sudah->values(),
            'belum' => $belum->values(),
            'canManage' => Gate::allows('manage', $classroom),
            'canDelete' => Gate::allows('manage', $classroom) && ! $assignment->hasStudentWork(),
        ]);
    }

    /** M05, FR-18–FR-20: detail tugas, status, kumpul foto. */
    private function forStudent(Request $request, Classroom $classroom, Assignment $assignment): View
    {
        $student = $request->user();
        $submission = $assignment->submissions()->where('student_id', $student->id)->with('files')->first();
        $submission?->setRelation('assignment', $assignment);
        $grade = $assignment->grades()->where('student_id', $student->id)->first();

        return view('tugas.show', [
            'classroom' => $classroom,
            'assignment' => $assignment,
            'submission' => $submission,
            'grade' => $grade,
            'comments' => $assignment->comments()->where('student_id', $student->id)->with('author')->get(),
            'status' => AssignmentStatus::for($assignment, $submission, $grade),
        ]);
    }
}
