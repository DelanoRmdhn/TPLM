{{-- Wali kelas: siswa rombel yang diwalikan dan reset kata sandi. --}}
@extends('layouts.app')

@section('title', 'Wali Kelas')
@section('back', route('guru.beranda'))
@section('back-label', 'Kembali ke Beranda')

@section('content')

    {{-- Kata sandi sementara (tampil sekali) --}}
    @if ($temp = session('temporary_password'))
        <section class="rounded-card bg-sunny-50 p-5 ring-2 ring-sunny/60">
            <p class="flex items-center gap-2 font-extrabold">
                <x-icon name="key" variant="fill" class="size-6 text-warning" />
                {{ $temp['title'] }}
            </p>
            <p class="mt-1">{{ $temp['name'] }} <span class="text-text-muted">({{ $temp['username'] }})</span></p>
            <p class="mt-3 text-caption font-bold text-text-muted">Kata sandi sementara</p>
            <p class="mt-1 rounded-control bg-surface px-4 py-3 text-center font-mono text-h1 font-extrabold tracking-widest">{{ $temp['password'] }}</p>
            <p class="mt-2 text-caption text-[#8a5a00]">Berikan ke siswa. Kata sandi ini hanya tampil sekali dan wajib diganti saat ia masuk.</p>
        </section>
    @endif

    @forelse ($rombels as $rombel)
        @php($students = $rombel->students)

        <section class="space-y-3">
            <x-section-title icon="users-three">Kelas {{ $rombel->name }}</x-section-title>

            <x-card padding="p-4">
                <h3 class="font-extrabold">Siswa ({{ $students->count() }})</h3>
                <p class="mt-1 text-caption text-text-muted">Siswa lupa kata sandi? Tekan Reset, lalu berikan kata sandi sementaranya.</p>
                <ul class="mt-3 grid gap-2 lg:grid-cols-2">
                    @forelse ($students as $student)
                        <li @class(['flex items-center gap-3 rounded-control bg-background p-3', 'opacity-60' => ! $student->is_active])>
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-100 text-caption font-extrabold text-brand">
                                {{ mb_strtoupper(mb_substr($student->name, 0, 1)) }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-bold">{{ $student->name }}</span>
                                <span class="inline-flex items-center gap-1 text-caption text-text-muted">
                                    <x-icon name="identification-card" class="size-4" />{{ $student->username }}
                                    @unless ($student->is_active) <span class="font-bold">(nonaktif)</span> @endunless
                                </span>
                            </span>
                            @if ($student->is_active)
                                <form method="POST" action="{{ route('guru.wali.reset-password', $student) }}"
                                    data-confirm-title="Reset kata sandi?" data-confirm="{{ $student->name.' akan mendapat kata sandi sementara yang wajib diganti saat masuk.' }}" data-confirm-label="Ya, reset">
                                    @csrf
                                    <x-button variant="soft" size="sm" icon="key">Reset</x-button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="rounded-control bg-background p-3 text-text-muted">Belum ada siswa di rombel ini.</li>
                    @endforelse
                </ul>
            </x-card>
        </section>
    @empty
        <x-card>
            <x-empty-state icon="users-three" title="Kamu belum menjadi wali kelas">Admin sekolah menetapkan wali kelas di menu Rombel.</x-empty-state>
        </x-card>
    @endforelse

@endsection
