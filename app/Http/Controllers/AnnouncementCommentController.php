<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AnnouncementComment;
use App\Models\Classroom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Komentar di pengumuman (FR-13, PB-20): guru dan siswa anggota kelas bisa berkomentar
 * selama komentar menyala dan kelas belum diarsipkan; guru pengajar bisa menghapus komentar.
 */
class AnnouncementCommentController extends Controller
{
    public function store(Request $request, Classroom $classroom, Announcement $announcement): RedirectResponse
    {
        Gate::authorize('view', $classroom);

        if ($classroom->isArchived()) {
            throw ValidationException::withMessages(['comment' => 'Kelas ini sudah diarsipkan.']);
        }
        if (! $announcement->comments_enabled) {
            throw ValidationException::withMessages(['comment' => 'Komentar dimatikan oleh guru.']);
        }

        $data = $request->validate([
            'comment' => ['required', 'string', 'max:'.AnnouncementComment::MAX_LENGTH],
        ], [
            'comment.required' => 'Tulis isinya dulu.',
            'comment.max' => 'Komentar maksimal '.AnnouncementComment::MAX_LENGTH.' karakter.',
        ]);

        $announcement->comments()->create([
            'author_id' => $request->user()->id,
            'body' => trim($data['comment']),
        ]);

        return redirect()->to(AnnouncementController::backToAnnouncement($classroom, $announcement))->with('status', 'Komentar terkirim.');
    }

    public function destroy(Classroom $classroom, Announcement $announcement, AnnouncementComment $comment): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        $comment->delete();

        return redirect()->to(AnnouncementController::backToAnnouncement($classroom, $announcement))->with('status', 'Komentar dihapus.');
    }
}
