<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MaterialController;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Notifications\AssignmentPublished;
use App\Notifications\AssignmentRescheduled;
use App\Services\AttachmentUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * M04: guru membuat tugas berisi judul, instruksi, lampiran, tenggat, nilai maksimal (FR-16, PB-11).
 * Tugas bisa langsung terbit atau dijadwalkan (FR-17, PB-21); yang terjadwal tersembunyi dari siswa
 * sampai waktunya, lalu dikabarkan oleh perintah tugas:terbitkan.
 */
class AssignmentController extends Controller
{
    public function create(Classroom $classroom): View
    {
        Gate::authorize('manage', $classroom);

        return view('tugas.create', [
            'classroom' => $classroom,
            'assignment' => new Assignment,
            'topics' => $classroom->topics()->get(),
        ]);
    }

    public function store(Request $request, Classroom $classroom, AttachmentUploader $uploader): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        $data = $this->validated($request, $classroom);
        $links = AttachmentUploader::parseLinks($data['links'] ?? null);
        $files = $request->file('files', []);
        $publishAt = self::publishAt($data);

        try {
            $assignment = DB::transaction(function () use ($request, $classroom, $data, $files, $links, $uploader, $publishAt) {
                $assignment = $classroom->assignments()->create([
                    'topic_id' => MaterialController::resolveTopicId($classroom, $data),
                    'author_id' => $request->user()->id,
                    'title' => $data['title'],
                    'instructions' => $data['instructions'] ?? null,
                    'publish_at' => $publishAt,
                    'due_at' => Carbon::createFromFormat('Y-m-d\TH:i', $data['due_at']),
                    'max_score' => $data['max_score'],
                ]);

                $uploader->store($assignment, $files, $links, "tugas/{$classroom->id}");

                return $assignment;
            });
        } catch (\Throwable $e) {
            $uploader->cleanup();
            throw $e;
        }

        if ($assignment->isScheduled()) {
            return redirect()->route('kelas.tugas.show', [$classroom, $assignment])
                ->with('status', self::scheduledMessage($assignment));
        }

        self::announce($classroom, $assignment);

        return redirect()->route('kelas.tugas.show', [$classroom, $assignment])
            ->with('status', 'Tugas berhasil diterbitkan.');
    }

    public function edit(Classroom $classroom, Assignment $assignment): View
    {
        Gate::authorize('manage', $classroom);

        $assignment->load('attachments');

        return view('tugas.create', [
            'classroom' => $classroom,
            'assignment' => $assignment,
            'topics' => $classroom->topics()->get(),
        ]);
    }

    /**
     * Status siswa (Belum dikerjakan/Terlambat) dihitung dari tenggat saat dibuka,
     * jadi kalau tenggat diubah, status ikut berubah sendiri.
     */
    public function update(Request $request, Classroom $classroom, Assignment $assignment, AttachmentUploader $uploader): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        $data = $this->validated($request, $classroom, $assignment);
        $links = AttachmentUploader::parseLinks($data['links'] ?? null);
        $files = $request->file('files', []);
        $remove = array_map('intval', $data['remove_attachments'] ?? []);
        // Jadwal terbit hanya bisa diubah selama tugas belum terbit
        $wasScheduled = $assignment->isScheduled();
        $publishAt = $wasScheduled ? self::publishAt($data) : $assignment->publish_at;

        try {
            DB::transaction(function () use ($classroom, $assignment, $data, $files, $links, $remove, $uploader, $publishAt) {
                $due = Carbon::createFromFormat('Y-m-d\TH:i', $data['due_at']);
                $assignment->update([
                    'topic_id' => MaterialController::resolveTopicId($classroom, $data),
                    'title' => $data['title'],
                    'instructions' => $data['instructions'] ?? null,
                    'publish_at' => $publishAt,
                    'due_at' => $due,
                    // Tenggat berubah: pengingat H-1 dikirim lagi untuk tenggat yang baru
                    'reminded_at' => $assignment->due_at->eq($due) ? $assignment->reminded_at : null,
                    'max_score' => $data['max_score'],
                ]);

                $uploader->remove($assignment, $remove);
                $uploader->store($assignment, $files, $links, "tugas/{$classroom->id}");
            });
        } catch (\Throwable $e) {
            $uploader->cleanup();
            throw $e;
        }

        $uploader->purgeRemoved();

        if ($assignment->isScheduled()) {
            return redirect()->route('kelas.tugas.show', [$classroom, $assignment])
                ->with('status', 'Tugas berhasil diubah. '.self::scheduledMessage($assignment));
        }

        if ($wasScheduled) {
            // Guru memilih "Terbitkan sekarang" untuk tugas yang tadinya terjadwal
            self::announce($classroom, $assignment);
        } elseif ($assignment->wasChanged('due_at')) {
            // Kabari siswa yang belum mengumpulkan kalau tenggatnya berubah
            Notification::send(
                $classroom->activeStudents()
                    ->whereNotIn('users.id', $assignment->submissions()->whereNotNull('submitted_at')->select('student_id'))
                    ->get(),
                new AssignmentRescheduled($assignment->setRelation('classroom', $classroom)),
            );
        }

        return redirect()->route('kelas.tugas.show', [$classroom, $assignment])
            ->with('status', $wasScheduled ? 'Tugas berhasil diterbitkan.' : 'Tugas berhasil diubah.');
    }

    /** Kabari semua siswa aktif bahwa tugas sudah terbit (PB-25). Dipakai juga perintah tugas:terbitkan. */
    public static function announce(Classroom $classroom, Assignment $assignment): void
    {
        Notification::send(
            $classroom->activeStudents()->get(),
            new AssignmentPublished($assignment->setRelation('classroom', $classroom)),
        );
        $assignment->forceFill(['announced_at' => now()])->save();
    }

    /** Mis. "Tugas akan terbit Senin, 30 November 2026 jam 07.00 WIB." */
    private static function scheduledMessage(Assignment $assignment): string
    {
        return 'Tugas akan terbit '.$assignment->publish_at->translatedFormat('l, j F Y').' jam '.$assignment->publish_at->format('H.i').' WIB.';
    }

    /** Waktu terbit dari form: null = terbitkan sekarang. */
    private static function publishAt(array $data): ?Carbon
    {
        return ($data['publish_mode'] ?? 'sekarang') === 'jadwal'
            ? Carbon::createFromFormat('Y-m-d\TH:i', $data['publish_at'])->startOfMinute()
            : null;
    }

    public function destroy(Classroom $classroom, Assignment $assignment): RedirectResponse
    {
        Gate::authorize('manage', $classroom);

        // Pengumpulan dan nilai siswa harus tetap ada
        if ($assignment->hasStudentWork()) {
            return redirect()->route('kelas.tugas.show', [$classroom, $assignment])
                ->withErrors(['tugas' => 'Tugas ini sudah dikumpulkan atau dinilai, jadi tidak bisa dihapus.']);
        }

        $assignment->delete();

        return redirect()->route('kelas.show', $classroom)->with('status', "Tugas {$assignment->title} dihapus.");
    }

    /**
     * Saat mengubah: tenggat lama yang sudah lewat boleh dibiarkan, tapi tenggat baru harus setelah sekarang.
     * Nilai maksimal tidak boleh di bawah nilai yang sudah diberikan.
     * Jadwal terbit hanya diperiksa untuk tugas baru atau yang masih terjadwal.
     */
    private function validated(Request $request, Classroom $classroom, ?Assignment $assignment = null): array
    {
        $dueUnchanged = $assignment !== null
            && $request->input('due_at') === $assignment->due_at?->format('Y-m-d\TH:i');
        $highestScore = $assignment ? (int) $assignment->grades()->max('score') : 0;
        $canSchedule = $assignment === null || $assignment->isScheduled();

        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'topic_id' => ['nullable', Rule::exists('topics', 'id')->where('classroom_id', $classroom->id)],
            'new_topic' => ['nullable', 'string', 'max:100'],
            'due_at' => ['required', 'date_format:Y-m-d\TH:i', ...($dueUnchanged ? [] : ['after:now'])],
            'max_score' => ['required', 'integer', 'min:'.max(1, $highestScore), 'max:100'],
            ...($canSchedule ? [
                'publish_mode' => ['nullable', Rule::in(['sekarang', 'jadwal'])],
                'publish_at' => ['exclude_unless:publish_mode,jadwal', 'required', 'date_format:Y-m-d\TH:i', 'after:now', 'before:due_at'],
            ] : []),
            ...AttachmentUploader::rules(),
            ...($assignment ? AttachmentUploader::removalRules() : []),
        ], [
            'title.required' => 'Judul wajib diisi.',
            'topic_id.exists' => 'Topik tidak ditemukan.',
            'due_at.required' => 'Tenggat wajib diisi.',
            'due_at.date_format' => 'Format tenggat tidak valid.',
            'due_at.after' => 'Tenggat harus setelah waktu sekarang.',
            'max_score.required' => 'Nilai maksimal wajib diisi.',
            'max_score.integer' => 'Nilai maksimal harus angka 1 sampai 100.',
            'max_score.min' => $highestScore > 1
                ? "Nilai maksimal tidak boleh di bawah nilai yang sudah diberikan ({$highestScore})."
                : 'Nilai maksimal harus angka 1 sampai 100.',
            'max_score.max' => 'Nilai maksimal harus angka 1 sampai 100.',
            'publish_at.required' => 'Waktu terbit wajib diisi.',
            'publish_at.date_format' => 'Format waktu terbit tidak valid.',
            'publish_at.after' => 'Waktu terbit harus setelah waktu sekarang.',
            'publish_at.before' => 'Waktu terbit harus sebelum tenggat.',
            ...AttachmentUploader::messages(),
        ]);
    }
}
