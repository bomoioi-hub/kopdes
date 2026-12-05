@extends('layouts.app')

@section('judul', 'Kunci Manajer')

@section('konten')
    <h1 class="h4 mb-3">Kunci Manajer</h1>
    <p class="text-muted">Daftar manajer yang kuncinya masih aktif di organisasi ini. Pencabutan hanya menonaktifkan kunci publik. Kunci privat tetap berada pada perangkat manajer, dan penerbitan atau penggantian kunci dilakukan lewat perangkat fisik.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('cabut')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="list-group bg-white">
        @forelse ($manajer as $m)
            <div class="list-group-item d-flex justify-content-between align-items-center">
                <span>{{ $m->name }}</span>
                <form method="POST" action="{{ route('kunci.cabut', $organisasi) }}" onsubmit="return confirm('Cabut kunci manajer ini?');">
                    @csrf
                    <input type="hidden" name="user_id" value="{{ $m->id }}">
                    <button class="btn btn-sm btn-outline-danger">Cabut kunci</button>
                </form>
            </div>
        @empty
            <div class="list-group-item text-muted">Tidak ada kunci aktif di organisasi ini.</div>
        @endforelse
    </div>
@endsection
