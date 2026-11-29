{{--
    Ringkasan aktivitas satu kelas untuk admin (PB-27): jumlah tugas + bilah tingkat pengumpulan.
    $activity dari App\Services\ClassroomActivity.
--}}
@props(['activity'])

@php
    $percent = $activity->percent;
    [$bar, $text] = match (true) {
        $percent === null => ['bg-border', 'text-text-muted'],
        $percent >= 75 => ['bg-success', 'text-success'],
        $percent >= 50 => ['bg-sunny', 'text-[#8a5a00]'],
        default => ['bg-danger', 'text-danger'],
    };
@endphp

<div {{ $attributes->class(['rounded-control bg-background p-3']) }}>
    <div class="flex items-center justify-between gap-2 text-caption">
        <span class="inline-flex items-center gap-1.5 font-bold">
            <x-icon name="clipboard-text" class="size-4 text-text-muted" />
            {{ $activity->assignments }} tugas
        </span>
        <span class="font-extrabold {{ $text }}">
            {{ $percent === null ? 'Belum ada tugas' : $percent.'% dikumpulkan' }}
        </span>
    </div>
    <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-border/70" role="img"
        aria-label="{{ $percent === null ? 'Belum ada tugas' : 'Tingkat pengumpulan '.$percent.' persen' }}">
        <div class="h-full rounded-full {{ $bar }}" style="width: {{ $percent ?? 0 }}%"></div>
    </div>
</div>
