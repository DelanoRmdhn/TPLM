{{--
    S1 Forum kelas (FR-12, FR-13, PB-19, PB-20): pengumuman guru (terbaru di atas) beserta komentar.
    Guru pengajar: buat, ubah, hapus pengumuman, matikan/nyalakan komentar, hapus komentar.
    Siswa: membaca dan berkomentar selama komentar menyala. Kelas arsip hanya bisa dibaca.
--}}
@extends('layouts.app')

@section('title', 'Forum '.$classroom->name)
@section('back', route(auth()->user()->homeRoute()))
@section('back-label', 'Kembali ke Beranda')
@section('topbar', 'overlay')

@section('hero')
    @include('kelas._hero')
@endsection

@section('content')

    @include('kelas._tabs', ['active' => 'forum'])

    @if ($classroom->isArchived())
        <p class="flex items-start gap-2 rounded-card bg-sunny-50 p-4 font-semibold text-[#8a5a00] ring-2 ring-sunny/60">
            <x-icon name="archive" variant="fill" class="mt-0.5 size-5 shrink-0" />
            Kelas ini diarsipkan. Forum hanya bisa dibaca.
        </p>
    @endif

    {{-- Guru: tulis pengumuman --}}
    @if ($canManage)
        <form method="POST" action="{{ route('kelas.pengumuman.store', $classroom) }}" enctype="multipart/form-data"
            class="space-y-3 rounded-card bg-surface p-5 shadow-card">
            @csrf
            <h2 class="flex items-center gap-2 text-h2 font-extrabold">
                <x-icon name="megaphone" class="size-6 text-brand" />
                Buat pengumuman
            </h2>
            <label for="body" class="sr-only">Isi pengumuman</label>
            <textarea id="body" name="body" rows="3" required maxlength="{{ \App\Models\Announcement::MAX_LENGTH }}"
                placeholder="Contoh: Besok bawa penggaris dan buku tulis kotak, ya."
                @class([
                    'w-full rounded-control border-2 bg-surface p-4 outline-none focus:border-brand focus:ring-4 focus:ring-brand-100',
                    'border-danger' => $errors->has('body'),
                    'border-border' => ! $errors->has('body'),
                ])>{{ old('body') }}</textarea>

            <details class="group rounded-control bg-background p-3" @if ($errors->hasAny(['files', 'files.*', 'links'])) open @endif>
                <summary class="flex min-h-10 cursor-pointer list-none items-center gap-2 font-bold text-brand">
                    <x-icon name="paperclip" class="size-5 shrink-0" />
                    <span class="min-w-0 flex-1">Tambah lampiran <span class="text-caption font-semibold text-text-muted">(boleh kosong)</span></span>
                    <x-icon name="caret-down" variant="bold" class="size-4 shrink-0 transition group-open:rotate-180" />
                </summary>
                <div class="mt-3 space-y-3">
                    <x-file-input name="files[]" label="File" types="pdf,jpg,jpeg,png,docx" :max-mb="10" optional multiple />
                    <x-textarea name="links" label="Tautan video YouTube" rows="2" optional hint="Satu tautan per baris." placeholder="https://www.youtube.com/watch?v=..." />
                </div>
            </details>

            <x-button icon="paper-plane-tilt" block>Kirim Pengumuman</x-button>
        </form>
    @endif

    {{-- Daftar pengumuman, terbaru di atas --}}
    @forelse ($announcements as $announcement)
        <article id="pengumuman-{{ $announcement->id }}" class="scroll-mt-24 space-y-4 rounded-card bg-surface p-5 shadow-card">
            <header class="flex items-start gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-full {{ $classroom->subject->solidClasses() }} font-extrabold">
                    {{ mb_strtoupper(mb_substr($announcement->author->name, 0, 1)) }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-extrabold">{{ $announcement->author->name }}</p>
                    <p class="text-caption text-text-muted">
                        {{ $announcement->created_at->translatedFormat('l, j M Y, H.i') }}
                        @if ($announcement->updated_at->gt($announcement->created_at->copy()->addMinute())) (diubah) @endif
                    </p>
                </div>

                @if ($canManage)
                    {{-- Menu pengumuman (guru) --}}
                    <details class="relative">
                        <summary class="flex size-11 cursor-pointer list-none items-center justify-center rounded-full text-text-muted hover:bg-background" aria-label="Menu pengumuman">
                            <x-icon name="dots-three" variant="bold" class="size-6" />
                        </summary>
                        <div class="absolute right-0 z-20 mt-1 w-60 space-y-1 rounded-control bg-surface p-1.5 shadow-raised">
                            <a href="{{ route('kelas.pengumuman.edit', [$classroom, $announcement]) }}" class="flex min-h-11 items-center gap-2 rounded-[10px] px-3 font-bold hover:bg-background">
                                <x-icon name="pencil-simple" class="size-5 text-brand" /> Ubah
                            </a>
                            <form method="POST" action="{{ route('kelas.pengumuman.toggle-komentar', [$classroom, $announcement]) }}">
                                @csrf
                                <button class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 text-left font-bold hover:bg-background">
                                    <x-icon :name="$announcement->comments_enabled ? 'chat-circle-slash' : 'chat-circle'" class="size-5 text-brand" />
                                    {{ $announcement->comments_enabled ? 'Matikan komentar' : 'Nyalakan komentar' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('kelas.pengumuman.destroy', [$classroom, $announcement]) }}"
                                data-confirm-title="Hapus pengumuman ini?" data-confirm="Pengumuman beserta komentarnya akan dihapus dan tidak bisa dikembalikan."
                                data-confirm-label="Ya, hapus" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <button class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 text-left font-bold text-danger hover:bg-danger-50">
                                    <x-icon name="trash" class="size-5" /> Hapus
                                </button>
                            </form>
                        </div>
                    </details>
                @endif
            </header>

            <p class="break-words whitespace-pre-line">{{ $announcement->body }}</p>

            @if ($announcement->attachments->isNotEmpty())
                <div class="space-y-2">
                    @foreach ($announcement->attachments as $attachment)
                        <x-attachment-link :attachment="$attachment" />
                    @endforeach
                </div>
            @endif

            {{-- Komentar (PB-20) --}}
            <section class="space-y-3 border-t-2 border-border pt-4" aria-label="Komentar">
                <p class="flex items-center gap-1.5 text-caption font-extrabold text-text-muted">
                    <x-icon name="chat-circle" class="size-4" />
                    {{ $announcement->comments->count() }} komentar
                </p>

                @foreach ($announcement->comments as $comment)
                    <div class="flex items-start gap-2.5">
                        <span @class([
                            'flex size-9 shrink-0 items-center justify-center rounded-full text-caption font-extrabold',
                            'bg-brand text-white' => $comment->author->isGuru(),
                            'bg-brand-100 text-brand' => ! $comment->author->isGuru(),
                        ])>{{ mb_strtoupper(mb_substr($comment->author->name, 0, 1)) }}</span>
                        <div class="min-w-0 flex-1 rounded-[16px] rounded-tl-[6px] bg-background px-3.5 py-2.5">
                            <p class="text-caption">
                                <span class="font-extrabold">{{ $comment->author->name }}</span>
                                @if ($comment->author->isGuru()) <span class="font-bold text-brand">Guru</span> @endif
                                <span class="text-text-muted">{{ $comment->created_at->translatedFormat('j M, H.i') }}</span>
                            </p>
                            <p class="mt-0.5 break-words whitespace-pre-line">{{ $comment->body }}</p>
                        </div>
                        @if ($canManage)
                            <form method="POST" action="{{ route('kelas.pengumuman.komentar.destroy', [$classroom, $announcement, $comment]) }}"
                                data-confirm-title="Hapus komentar ini?" data-confirm="{{ 'Komentar '.$comment->author->name.' akan dihapus.' }}"
                                data-confirm-label="Ya, hapus" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <button class="flex size-10 items-center justify-center rounded-full text-text-muted hover:bg-danger-50 hover:text-danger" aria-label="Hapus komentar {{ $comment->author->name }}">
                                    <x-icon name="trash" class="size-5" />
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach

                @if (! $announcement->comments_enabled)
                    <p class="flex items-center gap-1.5 rounded-control bg-background p-3 text-caption font-semibold text-text-muted">
                        <x-icon name="chat-circle-slash" class="size-4" />
                        Komentar dimatikan oleh guru.
                    </p>
                @elseif ($canComment)
                    <form method="POST" action="{{ route('kelas.pengumuman.komentar', [$classroom, $announcement]) }}" class="flex items-end gap-2">
                        @csrf
                        <input type="hidden" name="comment_for" value="{{ $announcement->id }}">
                        <label for="komentar-{{ $announcement->id }}" class="sr-only">Tulis komentar</label>
                        <textarea id="komentar-{{ $announcement->id }}" name="comment" rows="1" required maxlength="{{ \App\Models\AnnouncementComment::MAX_LENGTH }}"
                            placeholder="Tulis komentar..."
                            class="min-h-12 min-w-0 flex-1 resize-y rounded-control border-2 border-border bg-surface px-4 py-2.5 outline-none focus:border-brand focus:ring-4 focus:ring-brand-100">{{ old('comment_for') == $announcement->id ? old('comment') : '' }}</textarea>
                        <x-button variant="soft" icon="paper-plane-right" class="shrink-0" aria-label="Kirim komentar"><span class="sr-only sm:not-sr-only">Kirim</span></x-button>
                    </form>
                @endif
            </section>
        </article>
    @empty
        <x-card>
            <x-empty-state icon="megaphone" title="Belum ada pengumuman">
                {{ $canManage ? 'Tulis pengumuman pertama untuk kelasmu di atas.' : 'Belum ada pengumuman dari guru.' }}
            </x-empty-state>
        </x-card>
    @endforelse

    {{ $announcements->links() }}

@endsection
