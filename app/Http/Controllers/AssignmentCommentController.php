<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssignmentComment;
use App\Models\Classroom;
use App\Models\User;
use App\Notifications\PrivateCommentPosted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Komentar pribadi pada tugas (FR-22, PB-23). Satu percakapan per siswa per tugas,
 * hanya siswa itu dan guru pengajar yang bisa membaca dan menulis. Kelas arsip hanya bisa dibaca.
 */
class AssignmentCommentController extends Controller
{
    /** Siswa menulis di percakapannya sendiri (halaman detail tugas). */
    public function storeByStudent(Request $request, Classroom $classroom, Assignment $assignment): RedirectResponse
    {
        Gate::authorize('view', $classroom);
        abort_if($assignment->isScheduled(), 404);
        $this->ensureNotArchived($classroom);

        $student = $request->user();
        $comment = $this->store($request, $assignment, $student, $student);
        $classroom->teacher->notify(new PrivateCommentPosted($comment));

        return redirect()->to(route('kelas.tugas.show', [$classroom, $assignment]).'#komentar')
            ->with('status', 'Komentar terkirim ke guru.');
    }

    /** Guru membalas di percakapan seorang siswa (halaman beri nilai siswa itu). */
    public function storeByTeacher(Request $request, Classroom $classroom, Assignment $assignment, User $student): RedirectResponse
    {
        abort_unless($assignment->classroom_id === $classroom->id, 404);
        Gate::authorize('manage', $classroom);
        abort_unless($classroom->hasStudent($student), 404);

        $comment = $this->store($request, $assignment, $student, $request->user());
        $student->notify(new PrivateCommentPosted($comment));

        return redirect()->to(route('kelas.tugas.nilai.edit', [$classroom, $assignment, $student]).'#komentar')
            ->with('status', "Komentar terkirim ke {$student->name}.");
    }

    private function store(Request $request, Assignment $assignment, User $student, User $author): AssignmentComment
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.AssignmentComment::MAX_LENGTH],
        ], [
            'body.required' => 'Tulis komentarnya dulu.',
            'body.max' => 'Komentar maksimal '.AssignmentComment::MAX_LENGTH.' karakter.',
        ]);

        return $assignment->comments()->create([
            'student_id' => $student->id,
            'author_id' => $author->id,
            'body' => trim($data['body']),
        ])->setRelation('assignment', $assignment)->setRelation('author', $author);
    }

    private function ensureNotArchived(Classroom $classroom): void
    {
        if ($classroom->isArchived()) {
            throw ValidationException::withMessages(['body' => 'Kelas ini sudah diarsipkan.']);
        }
    }
}
