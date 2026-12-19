@extends('layouts.app')

@section('judul', 'Paket Impor')

@section('konten')
    <h1 class="kp-judul mb-3">Paket Impor</h1>
    <p class="text-muted">Paket penjualan offline yang sudah diimpor dari unit ini. Buka tanda terima untuk mencetak bukti penerimaan.</p>

    <div class="list-group bg-white">
        @forelse ($paket as $p)
            <a class="list-group-item list-group-item-action d-flex justify-content-between" href="{{ route('impor.tanda-terima', [$organisasi, $p->id]) }}">
                <span>{{ $p->id }}</span>
                <span class="text-muted">{{ $p->jumlah_penjualan }} penjualan · {{ $p->status }} · {{ $p->diterima_at }}</span>
            </a>
        @empty
            <div class="list-group-item text-muted">Belum ada paket yang diimpor dari unit ini.</div>
        @endforelse
    </div>
@endsection
