@extends('layouts.app')

@section('judul', $judul)

@section('konten')
    <h1 class="kp-judul mb-3">{{ $judul }}</h1>
    <p class="text-muted">Pilih organisasi yang ingin Anda kelola.</p>

    <div class="list-group bg-white">
        @forelse ($organisasi as $o)
            <a class="list-group-item list-group-item-action" href="{{ route($rute, $o->id) }}">
                {{ $o->name }}
            </a>
        @empty
            <div class="list-group-item text-muted">Tidak ada organisasi yang bisa Anda kelola di menu ini.</div>
        @endforelse
    </div>
@endsection
