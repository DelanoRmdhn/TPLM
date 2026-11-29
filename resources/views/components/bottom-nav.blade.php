{{--
    Navigasi bawah (HP & tablet). Pil biru yang melayang di atas garis gestur; setiap menu berisi ikon + label,
    menu aktif jadi kapsul putih. Di layar lebar (lg) diganti sidebar (components/sidebar).
--}}
@props(['unread' => 0])

@php($items = \App\Support\Navigation::for(auth()->user(), request(), $unread))

<nav aria-label="Navigasi utama" class="pointer-events-none fixed inset-x-0 bottom-nav-offset z-40 px-safe lg:hidden">
    <ul class="pointer-events-auto mx-auto flex h-[68px] max-w-md items-center gap-1 rounded-full bg-brand px-2 shadow-[0_10px_30px_rgb(37_99_235/0.35)]">
        @foreach ($items as $item)
            <li class="flex min-w-0 flex-1">
                <a href="{{ route($item['route']) }}" @if ($item['active']) aria-current="page" @endif
                    @class([
                        'relative flex h-14 w-full flex-col items-center justify-center gap-0.5 rounded-[22px] transition',
                        'bg-white text-brand' => $item['active'],
                        'text-white/80 hover:text-white active:bg-white/15' => ! $item['active'],
                    ])>
                    <x-icon :name="$item['icon']" :variant="$item['active'] ? 'fill' : 'regular'" class="size-6" />
                    {{-- NFR-06: ikon selalu disertai teks --}}
                    <span class="max-w-full truncate px-0.5 text-[11px] leading-tight font-extrabold">{{ $item['label'] }}</span>
                    @if ($item['badge'] > 0)
                        <span class="absolute top-1 right-[calc(50%-22px)] flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-danger px-1 text-[11px] leading-none font-extrabold text-white ring-2 ring-brand">
                            {{ $item['badge'] > 9 ? '9+' : $item['badge'] }}<span class="sr-only"> belum dibaca</span>
                        </span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</nav>
