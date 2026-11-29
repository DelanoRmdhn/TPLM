<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Classroom;
use App\Notifications\AnnouncementPosted;
use App\Services\AttachmentUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Forum kelas (FR-12, FR-13, PB-19, PB-20): pengumuman guru berisi teks + lampiran, terbaru di atas.
 * Semua anggota kelas bisa membaca; hanya guru pengajar yang membuat, mengubah, menghapus,
 * dan menyalakan/mematikan komentar. Kelas arsip hanya bisa dibaca.
 */
class AnnouncementController extends Controller
{
    public function index(Classroom $classroom): View
    {
        Gate::authorize('view', $classroom);

        $classroom->load(['teacher', 'subject']);

        return view('kelas.forum', [
            'classroom' => $classroom,
            'announcements' => $classroom->announcements()
                ->with(['author', 'attachments', 'comments.author'])
                ->paginate(10),
            'canManage' => Gate::allows('manage', $classroom),
            'canComment' => ! $classroom->isArchived(),
        ]);
    }

    public function store(Request $request, Classroom $classroom, AttachmentUploader $uploader): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        $data = $this->validated($request);
        $links = AttachmentUploader::parseLinks($data['links'] ?? null);
        $files = $request->file('files', []);

        try {
            $announcement = DB::transaction(function () use ($request, $classroom, $data, $files, $links, $uploader) {
                $announcement = $classroom->announcements()->create([
                    'author_id' => $request->user()->id,
                    'body' => trim($data['body']),
                ]);
                $uploader->store($announcement, $files, $links, "pengumuman/{$classroom->id}");

                return $announcement;
            });
        } catch (\Throwable $e) {
            $uploader->cleanup();
            throw $e;
        }

        Notification::send(
            $classroom->activeStudents()->get(),
            new AnnouncementPosted($announcement->setRelation('classroom', $classroom)),
        );

        return redirect()->route('kelas.forum', $classroom)->with('status', 'Pengumuman terkirim ke semua siswa.');
    }

    public function edit(Classroom $classroom, Announcement $announcement): View
    {
        Gate::authorize('manage', $classroom);

        return view('kelas.pengumuman-ubah', [
            'classroom' => $classroom,
            'announcement' => $announcement->load('attachments'),
        ]);
    }

    public function update(Request $request, Classroom $classroom, Announcement $announcement, AttachmentUploader $uploader): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        $data = $this->validated($request, editing: true);
        $links = AttachmentUploader::parseLinks($data['links'] ?? null);
        $files = $request->file('files', []);
        $remove = array_map('intval', $data['remove_attachments'] ?? []);

        try {
            DB::transaction(function () use ($classroom, $announcement, $data, $files, $links, $remove, $uploader) {
                $announcement->update(['body' => trim($data['body'])]);
                $uploader->remove($announcement, $remove);
                $uploader->store($announcement, $files, $links, "pengumuman/{$classroom->id}");
            });
        } catch (\Throwable $e) {
            $uploader->cleanup();
            throw $e;
        }

        $uploader->purgeRemoved();

        return redirect()->to(route('kelas.forum', $classroom).'#pengumuman-'.$announcement->id)
            ->with('status', 'Pengumuman berhasil diubah.');
    }

    public function destroy(Classroom $classroom, Announcement $announcement): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        $announcement->delete();

        return redirect()->route('kelas.forum', $classroom)->with('status', 'Pengumuman dihapus.');
    }

    /** PB-20: guru mematikan atau menyalakan lagi komentar di satu pengumuman. */
    public function toggleComments(Classroom $classroom, Announcement $announcement): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        $announcement->update(['comments_enabled' => ! $announcement->comments_enabled]);

        return redirect()->to(self::backToAnnouncement($classroom, $announcement))
            ->with('status', $announcement->comments_enabled ? 'Komentar dinyalakan.' : 'Komentar dimatikan.');
    }

    /** Kembali ke halaman forum yang sedang dibuka (bisa halaman 2 dst.), tepat di pengumuman itu. */
    public static function backToAnnouncement(Classroom $classroom, Announcement $announcement): string
    {
        $previous = url()->previous();
        $forum = route('kelas.forum', $classroom);
        $base = str_starts_with($previous, $forum) ? strtok($previous, '#') : $forum;

        return $base.'#pengumuman-'.$announcement->id;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $editing = false): array
    {
        return $request->validate([
            'body' => ['required', 'string', 'max:'.Announcement::MAX_LENGTH],
            ...AttachmentUploader::rules(),
            ...($editing ? AttachmentUploader::removalRules() : []),
        ], [
            'body.required' => 'Tulis isinya dulu.',
            'body.max' => 'Pengumuman maksimal '.Announcement::MAX_LENGTH.' karakter.',
            ...AttachmentUploader::messages(),
        ]);
    }
}
