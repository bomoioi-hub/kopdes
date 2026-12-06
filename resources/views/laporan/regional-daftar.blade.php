@extends('layouts.app')

@section('judul', 'Laporan Regional')

@section('konten')
    <h1 class="kp-judul mb-3">Laporan Regional</h1>
    <p class="text-muted">Pilih provinsi yang berada dalam cakupan wewenang Anda.</p>

    <div class="list-group bg-white">
        @forelse ($provinsi as $p)
            <a class="list-group-item list-group-item-action" href="{{ route('laporan.regional.tampil', $p->code) }}">
                {{ $p->name }} <small class="text-muted">({{ $p->code }})</small>
            </a>
        @empty
            <div class="list-group-item text-muted">Tidak ada provinsi dalam cakupan akun ini.</div>
        @endforelse
    </div>
@endsection
