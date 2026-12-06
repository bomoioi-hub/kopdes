@extends('layouts.app')

@section('judul', 'Laporan Keuangan')

@section('konten')
    <h1 class="kp-judul mb-3">Laporan Keuangan</h1>
    <p class="text-muted">Pilih koperasi induk yang laporan keuangannya ingin Anda lihat.</p>

    <div class="list-group bg-white">
        @forelse ($organisasi as $o)
            <a class="list-group-item list-group-item-action" href="{{ route('laporan.keuangan.tampil', $o->id) }}">
                {{ $o->name }}
            </a>
        @empty
            <div class="list-group-item text-muted">Tidak ada koperasi yang dapat Anda lihat laporan keuangannya.</div>
        @endforelse
    </div>
@endsection
