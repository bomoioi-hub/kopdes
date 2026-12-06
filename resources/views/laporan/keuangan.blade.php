@extends('layouts.app')

@section('judul', 'Laporan Keuangan ' . $namaKoperasi)

@section('konten')
    <h1 class="kp-judul mb-1">Laporan Keuangan {{ $namaKoperasi }}</h1>
    <p class="text-muted mb-4">
        Neraca per {{ \Carbon\Carbon::parse($sampai)->locale('id')->translatedFormat('d F Y') }}.
        Laba rugi periode {{ \Carbon\Carbon::parse($dari)->locale('id')->translatedFormat('d F Y') }} sampai {{ \Carbon\Carbon::parse($sampai)->locale('id')->translatedFormat('d F Y') }}.
    </p>

    <div class="alert {{ $neraca['seimbang'] ? 'alert-success' : 'alert-danger' }}">
        Neraca {{ $neraca['seimbang'] ? 'seimbang' : 'tidak seimbang' }}:
        total aset Rp {{ number_format($neraca['total_aset'], 2, ',', '.') }},
        total pasiva Rp {{ number_format($neraca['total_pasiva'], 2, ',', '.') }}.
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <h2 class="h6">Neraca</h2>
            <table class="table table-sm table-bordered bg-white">
                <thead class="table-light"><tr><th>Kode</th><th>Nama akun</th><th class="text-end">Saldo (Rp)</th></tr></thead>
                <tbody>
                    @foreach (['aset' => 'Aset', 'kewajiban' => 'Kewajiban', 'modal' => 'Modal'] as $kelompok => $judul)
                        <tr class="table-secondary"><td colspan="3"><strong>{{ $judul }}</strong></td></tr>
                        @forelse ($neraca[$kelompok] as $akun)
                            <tr>
                                <td>{{ $akun['kode'] }}</td>
                                <td>{{ $akun['nama'] }}</td>
                                <td class="text-end">{{ number_format($akun['saldo'], 2, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">Belum ada transaksi.</td></tr>
                        @endforelse
                    @endforeach
                    <tr>
                        <td colspan="2">Laba tahun berjalan</td>
                        <td class="text-end">{{ number_format($neraca['laba_tahun_berjalan'], 2, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="col-lg-6">
            <h2 class="h6">Laba rugi</h2>
            <table class="table table-sm table-bordered bg-white">
                <thead class="table-light"><tr><th>Kode</th><th>Nama akun</th><th class="text-end">Saldo (Rp)</th></tr></thead>
                <tbody>
                    @foreach (['pendapatan' => 'Pendapatan', 'beban' => 'Beban'] as $kelompok => $judul)
                        <tr class="table-secondary"><td colspan="3"><strong>{{ $judul }}</strong></td></tr>
                        @forelse ($labaRugi[$kelompok] as $akun)
                            <tr>
                                <td>{{ $akun['kode'] }}</td>
                                <td>{{ $akun['nama'] }}</td>
                                <td class="text-end">{{ number_format($akun['saldo'], 2, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">Belum ada transaksi.</td></tr>
                        @endforelse
                    @endforeach
                    <tr><td colspan="2">Total pendapatan</td><td class="text-end">{{ number_format($labaRugi['total_pendapatan'], 2, ',', '.') }}</td></tr>
                    <tr><td colspan="2">Total beban</td><td class="text-end">{{ number_format($labaRugi['total_beban'], 2, ',', '.') }}</td></tr>
                    <tr class="table-light"><td colspan="2"><strong>Laba bersih</strong></td><td class="text-end"><strong>{{ number_format($labaRugi['laba_bersih'], 2, ',', '.') }}</strong></td></tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection
