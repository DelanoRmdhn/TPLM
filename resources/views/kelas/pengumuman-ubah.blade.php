{{-- Ubah pengumuman forum kelas (PB-19): isi, hapus lampiran lama, tambah lampiran. --}}
@extends('layouts.app')

@section('title', 'Ubah Pengumuman')
@section('width', 'narrow')
@section('back', route('kelas.forum', $classroom).'#pengumuman-'.$announcement->id)
@section('back-label', 'Kembali ke Forum')

@section('content')

    <form method="POST" enctype="multipart/form-data" action="{{ route('kelas.pengumuman.update', [$classroom, $announcement]) }}" class="space-y-5">
        @csrf
        @method('PUT')

        <x-card class="space-y-4">
            <p class="flex items-center gap-2 text-caption font-bold text-text-muted">
                <x-subject-icon :subject="$classroom->subject" class="size-8! rounded-[10px]! [&_svg]:size-5!" />
                {{ $classroom->name }}
            </p>
            <x-textarea name="body" label="Isi pengumuman" :value="$announcement->body" rows="5" required maxlength="{{ \App\Models\Announcement::MAX_LENGTH }}" />
        </x-card>

        <x-card class="space-y-4">
            <h2 class="flex items-center gap-2 text-h2 font-extrabold">
                <x-icon name="paperclip" class="size-6 text-brand" />
                Lampiran
            </h2>
            @include('materi._lampiran-lama', ['attachments' => $announcement->attachments])
            <x-file-input name="files[]" label="Tambah file" types="pdf,jpg,jpeg,png,docx" :max-mb="10" optional multiple />
            <x-textarea name="links" label="Tautan video YouTube" rows="2" optional hint="Satu tautan per baris." placeholder="https://www.youtube.com/watch?v=..." />
        </x-card>

        <x-button icon="floppy-disk" size="lg" block>Simpan Perubahan</x-button>
    </form>

@endsection
