@extends('layouts.app')

@section('judul', 'Laporan Nasional')

@section('konten')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="kp-judul mb-0">Laporan Nasional</h1>
        <a href="{{ route('laporan.nasional.csv') }}" class="btn btn-outline-primary btn-sm">Unduh CSV</a>
    </div>
    <p class="text-muted">Angka agregat dari seluruh provinsi yang database regionalnya aktif. Nama anggota dan rincian transaksi tidak ditampilkan.</p>

    <div class="row g-3 mb-4">
        <div class="col-md-4 col-lg-2"><div class="card card-body"><small class="text-muted">Koperasi</small><span class="h5">{{ number_format($data['total']['koperasi'], 0, ',', '.') }}</span></div></div>
        <div class="col-md-4 col-lg-2"><div class="card card-body"><small class="text-muted">Unit</small><span class="h5">{{ number_format($data['total']['unit'], 0, ',', '.') }}</span></div></div>
        <div class="col-md-4 col-lg-2"><div class="card card-body"><small class="text-muted">Anggota aktif</small><span class="h5">{{ number_format($data['total']['anggota_aktif'], 0, ',', '.') }}</span></div></div>
        <div class="col-md-6 col-lg-3"><div class="card card-body"><small class="text-muted">Penjualan bersih (Rp)</small><span class="h5">{{ number_format($data['total']['penjualan_bersih'], 2, ',', '.') }}</span></div></div>
        <div class="col-md-6 col-lg-3"><div class="card card-body"><small class="text-muted">Simpanan (Rp)</small><span class="h5">{{ number_format($data['total']['simpanan'], 2, ',', '.') }}</span></div></div>
    </div>

    <h2 class="h6">Per provinsi</h2>
    <div class="table-responsive">
        <table class="table table-sm table-bordered bg-white align-middle">
            <thead class="table-light">
                <tr>
                    <th>Kode</th>
                    <th>Status</th>
                    <th class="text-end">Koperasi</th>
                    <th class="text-end">Unit</th>
                    <th class="text-end">Anggota aktif</th>
                    <th class="text-end">Penjualan bersih</th>
                    <th class="text-end">Simpanan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data['per_provinsi'] as $p)
                    <tr>
                        <td>{{ $p['provinsi'] }}</td>
                        @if ($p['status'] === 'tersedia')
                            <td>Tersedia</td>
                            <td class="text-end">{{ number_format($p['koperasi'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($p['unit'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($p['anggota_aktif'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($p['penjualan_bersih'], 2, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($p['simpanan'], 2, ',', '.') }}</td>
                        @else
                            <td colspan="5" class="text-danger">Tidak dapat dihubungi, dicatat untuk ditindaklanjuti</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Belum ada database regional yang aktif.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
