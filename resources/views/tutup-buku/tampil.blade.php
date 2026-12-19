@extends('layouts.app')

@section('judul', 'SHU '.$periode->year)

@section('konten')
    <div class="mb-2"><a href="{{ route('tutup-buku.daftar', $organisasi->id) }}" class="small">&larr; Kembali ke tutup buku</a></div>
    <h1 class="kp-judul mb-1">SHU Tahun {{ $periode->year }}</h1>
    <p class="text-muted">{{ $organisasi->name }} · ditutup {{ \Illuminate\Support\Carbon::parse($periode->closed_at)->format('d/m/Y H:i') }} oleh {{ $penutup ?? '-' }}</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-6"><div class="card card-body"><small class="text-muted">Laba bersih (Rp)</small><span class="h5">{{ number_format($periode->laba_bersih, 2, ',', '.') }}</span></div></div>
        <div class="col-md-6"><div class="card card-body"><small class="text-muted">SHU dibagi (Rp)</small><span class="h5">{{ number_format($periode->shu_dibagi, 2, ',', '.') }}</span></div></div>
    </div>

    @if ($alokasi->isEmpty())
        <p class="text-muted">Tidak ada SHU yang dibagi karena laba bersih tahun ini tidak positif.</p>
    @else
        <div class="row g-4">
            <div class="col-lg-5">
                <h2 class="h6">Pembagian per kategori</h2>
                <table class="table table-sm bg-white">
                    @foreach ($alokasi as $a)
                        <tr><td>{{ $kategori[$a->kategori] ?? $a->kategori }}</td><td class="text-end">{{ number_format($a->jumlah, 2, ',', '.') }}</td></tr>
                    @endforeach
                </table>
            </div>
            <div class="col-lg-7">
                <h2 class="h6">Jasa anggota per anggota</h2>
                <div class="table-responsive">
                    <table class="table table-sm bg-white align-middle">
                        <thead class="table-light"><tr><th>No. anggota</th><th>Nama</th><th>Unit</th><th class="text-end">Bagian (Rp)</th></tr></thead>
                        <tbody>
                            @forelse ($anggota as $m)
                                <tr><td>{{ $m->member_number }}</td><td>{{ $m->name }}</td><td>{{ $m->unit }}</td><td class="text-end">{{ number_format($m->jumlah, 2, ',', '.') }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">Tidak ada anggota dengan saldo simpanan di akhir tahun.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
@endsection
