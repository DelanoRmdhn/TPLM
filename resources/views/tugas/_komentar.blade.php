{{--
    Komentar pribadi pada tugas (FR-22, PB-23): percakapan satu siswa dengan guru pengajar.
    $comments: komentar percakapan ini (dengan author), $action: URL kirim (null = hanya baca, mis. kelas arsip),
    $hint: keterangan siapa yang bisa membaca, $placeholder: contoh isi.
--}}
<section id="komentar" class="scroll-mt-24 space-y-3 rounded-card bg-surface p-5 shadow-card">
    <div>
        <h2 class="flex items-center gap-2 text-h2 font-extrabold">
            <x-icon name="chat-circle-dots" class="size-6 text-brand" />
            Komentar pribadi
        </h2>
        <p class="mt-1 flex items-center gap-1.5 text-caption text-text-muted">
            <x-icon name="lock-simple" class="size-4" />
            {{ $hint }}
        </p>
    </div>

    @if ($comments->isNotEmpty())
        <ol class="space-y-2.5">
            @foreach ($comments as $comment)
                @php($mine = $comment->author_id === auth()->id())
                <li @class(['flex', 'justify-end' => $mine])>
                    <div @class([
                        'max-w-[85%] rounded-[18px] px-4 py-2.5',
                        'rounded-br-[6px] bg-brand text-white' => $mine,
                        'rounded-bl-[6px] bg-background text-text' => ! $mine,
                    ])>
                        <p @class(['text-caption font-bold', 'text-white/80' => $mine, 'text-text-muted' => ! $mine])>
                            {{ $mine ? 'Kamu' : $comment->author->name }}
                            <span class="font-semibold">{{ $comment->created_at->translatedFormat('j M, H.i') }}</span>
                        </p>
                        <p class="mt-0.5 break-words whitespace-pre-line">{{ $comment->body }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($action)
        <form method="POST" action="{{ $action }}" class="space-y-2">
            @csrf
            <label for="komentar-body" class="sr-only">Tulis komentar pribadi</label>
            <textarea id="komentar-body" name="body" rows="2" required maxlength="{{ \App\Models\AssignmentComment::MAX_LENGTH }}"
                placeholder="{{ $placeholder }}"
                class="w-full rounded-control border-2 border-border bg-surface p-4 outline-none focus:border-brand focus:ring-4 focus:ring-brand-100">{{ old('body') }}</textarea>
            <x-button variant="soft" icon="paper-plane-right" block>Kirim Komentar</x-button>
        </form>
    @elseif ($comments->isEmpty())
        <p class="rounded-control bg-background p-3 text-caption text-text-muted">Belum ada komentar.</p>
    @endif
</section>
