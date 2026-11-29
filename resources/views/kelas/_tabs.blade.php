{{-- Tab halaman kelas: Tugas & Materi atau Forum (PB-19). $active: 'tugas' | 'forum'. --}}
<nav aria-label="Bagian kelas" class="grid grid-cols-2 gap-1.5 rounded-card bg-surface p-1.5 shadow-card">
    @foreach ([
        'tugas' => ['kelas.show', 'books', 'Tugas & Materi'],
        'forum' => ['kelas.forum', 'megaphone', 'Forum'],
    ] as $key => [$route, $icon, $label])
        <a href="{{ route($route, $classroom) }}" @if ($active === $key) aria-current="page" @endif
            @class([
                'flex min-h-12 items-center justify-center gap-2 rounded-[14px] font-extrabold transition',
                'bg-brand text-white shadow-button' => $active === $key,
                'text-text-muted hover:bg-brand-50 hover:text-brand' => $active !== $key,
            ])>
            <x-icon :name="$icon" :variant="$active === $key ? 'fill' : 'regular'" class="size-5" />
            {{ $label }}
        </a>
    @endforeach
</nav>
