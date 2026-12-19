@extends('layouts.app')

@section('judul', 'Penjualan & Retur')

@section('konten')
    <h1 class="kp-judul mb-1">Penjualan & Retur</h1>
    <p class="text-muted">
        {{ $organisasi->name }}.
        @if ($peran === 'unit')
            Penjualan di unit ini. Buka sebuah penjualan untuk mencatat retur barang.
        @else
            Penjualan di seluruh unit koperasi. Buka sebuah penjualan untuk membatalkannya.
        @endif
    </p>

    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-auto">
            <label class="form-label" for="dari">Dari</label>
            <input type="date" id="dari" name="dari" class="form-control form-control-sm" value="{{ $dari }}">
        </div>
        <div class="col-auto">
            <label class="form-label" for="sampai">Sampai</label>
            <input type="date" id="sampai" name="sampai" class="form-control form-control-sm" value="{{ $sampai }}">
        </div>
        <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Tampilkan</button></div>
    </form>

    <div class="table-responsive">
        <table class="table table-sm table-hover bg-white align-middle">
            <thead class="table-light">
                <tr>
                    <th>Waktu</th>
                    @if ($peran === 'induk') <th>Unit</th> @endif
                    <th>Kasir</th><th class="text-end">Jenis barang</th><th class="text-end">Total (Rp)</th><th>Status</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($penjualan as $p)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($p->waktu)->format('d/m/Y H:i') }}</td>
                        @if ($peran === 'induk') <td>{{ $p->unit }}</td> @endif
                        <td>{{ $kasir[$p->cashier_user_id] ?? '-' }}</td>
                        <td class="text-end">{{ $p->jumlah_barang }}</td>
                        <td class="text-end">{{ number_format($p->total, 2, ',', '.') }}</td>
                        <td><span class="badge {{ $status[$p->status][1] ?? 'bg-secondary' }}">{{ $status[$p->status][0] ?? $p->status }}</span></td>
                        <td class="text-end"><a href="{{ route('penjualan.tampil', [$organisasi->id, $p->id]) }}" class="btn btn-sm btn-outline-primary">Buka</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Tidak ada penjualan pada rentang tanggal ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
