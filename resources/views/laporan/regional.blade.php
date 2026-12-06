@extends('layouts.app')

@section('judul', 'Laporan Regional ' . $namaProvinsi)

@section('konten')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="kp-judul mb-0">Laporan Regional {{ $namaProvinsi ?? $data['provinsi'] }}</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('laporan.regional.peta', $data['provinsi']) }}" class="btn btn-outline-secondary btn-sm">Peta persebaran</a>
            <a href="{{ route('laporan.regional.csv', $data['provinsi']) }}" class="btn btn-outline-primary btn-sm">Unduh CSV</a>
        </div>
    </div>
    <p class="text-muted">Rincian per koperasi dalam provinsi ini. Angka hanya berisi ringkasan, tanpa nama atau nomor anggota.</p>

    <div class="row g-3 mb-4">
        <div class="col-md-4 col-lg-2"><div class="card card-body"><small class="text-muted">Koperasi</small><span class="h5">{{ number_format($data['total']['koperasi'], 0, ',', '.') }}</span></div></div>
        <div class="col-md-4 col-lg-2"><div class="card card-body"><small class="text-muted">Unit</small><span class="h5">{{ number_format($data['total']['unit'], 0, ',', '.') }}</span></div></div>
        <div class="col-md-4 col-lg-2"><div class="card card-body"><small class="text-muted">Anggota aktif</small><span class="h5">{{ number_format($data['total']['anggota_aktif'], 0, ',', '.') }}</span></div></div>
        <div class="col-md-6 col-lg-3"><div class="card card-body"><small class="text-muted">Penjualan bersih (Rp)</small><span class="h5">{{ number_format($data['total']['penjualan_bersih'], 2, ',', '.') }}</span></div></div>
        <div class="col-md-6 col-lg-3"><div class="card card-body"><small class="text-muted">Simpanan (Rp)</small><span class="h5">{{ number_format($data['total']['simpanan'], 2, ',', '.') }}</span></div></div>
    </div>

    <div class="table-responsive">
        <table class="table table-sm table-bordered bg-white align-middle">
            <thead class="table-light">
                <tr>
                    <th>Koperasi</th>
                    <th class="text-end">Unit</th>
                    <th class="text-end">Anggota aktif</th>
                    <th class="text-end">Penjualan bersih</th>
                    <th class="text-end">Simpanan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data['koperasi'] as $k)
                    <tr>
                        <td>{{ $k['nama'] }}</td>
                        <td class="text-end">{{ number_format($k['unit'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($k['anggota_aktif'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($k['penjualan_bersih'], 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($k['simpanan'], 2, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada koperasi aktif di provinsi ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
