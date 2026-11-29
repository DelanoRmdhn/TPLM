{{-- Kepala halaman kelas: blok berwarna mapel berisi nama kelas, guru, dan tahun ajaran. --}}
<x-subject-hero :subject="$classroom->subject">
    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/25 px-3 py-1 text-caption font-extrabold">
        <x-icon :name="$classroom->subject->iconName()" variant="fill" class="size-4" />
        {{ $classroom->subject->name }}
    </span>
    <h1 class="mt-3 text-display font-extrabold">{{ $classroom->name }}</h1>
    <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 font-semibold opacity-90">
        <span class="inline-flex items-center gap-1.5"><x-icon name="chalkboard-teacher" class="size-5" />{{ $classroom->teacher->name }}</span>
        <span class="inline-flex items-center gap-1.5"><x-icon name="calendar-blank" class="size-5" />{{ $classroom->academic_year }}</span>
    </p>
</x-subject-hero>
