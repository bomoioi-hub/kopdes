@extends('layouts.app')

@section('judul', 'Tutup Buku & SHU')

@section('konten')
    <h1 class="kp-judul mb-1">Tutup Buku & SHU</h1>
    <p class="text-muted">{{ $organisasi->name }}. Tutup buku memindahkan pendapatan dan beban satu tahun ke SHU, lalu membagi SHU menurut persentase di bawah. Langkah ini tidak dapat dibatalkan.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @foreach (['tutup', 'konfirmasi', 'tahun'] as $kunci)
        @error($kunci)
            <div class="alert alert-danger">{{ $message }}</div>
        @enderror
    @endforeach

    <div class="row g-4 mb-4 align-items-start">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Tutup buku</h2>
                    @if ($kandidat === [])
                        <p class="text-muted mb-0">Belum ada tahun buku yang sudah berakhir dan belum ditutup. Tahun {{ $tahunBerjalan }} baru bisa ditutup setelah 31 Desember {{ $tahunBerjalan }}.</p>
                    @else
                        <form method="POST" action="{{ route('tutup-buku.tutup', $organisasi->id) }}">
                            @csrf
                            <table class="table table-sm align-middle">
                                <thead class="table-light"><tr><th></th><th>Tahun</th><th class="text-end">Laba bersih sementara (Rp)</th></tr></thead>
                                <tbody>
                                    @foreach ($kandidat as $tahun => $laba)
                                        <tr>
                                            <td><input class="form-check-input" type="radio" name="tahun" id="tahun{{ $tahun }}" value="{{ $tahun }}" @checked($loop->first) required></td>
                                            <td><label for="tahun{{ $tahun }}">{{ $tahun }}</label></td>
                                            <td class="text-end">{{ number_format($laba, 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="konfirmasi" id="konfirmasi" value="1" required>
                                <label class="form-check-label" for="konfirmasi">Saya mengerti bahwa tutup buku tidak dapat dibatalkan dan SHU akan langsung dibagi.</label>
                            </div>
                            <button class="btn btn-primary btn-sm" onclick="return confirm('Tutup buku tahun yang dipilih sekarang?');">Tutup buku</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Pembagian SHU</h2>
                    <table class="table table-sm mb-2">
                        @foreach ($persen as $kode => $p)
                            <tr><td>{{ $kategori[$kode] ?? $kode }}</td><td class="text-end">{{ $kode === 'cadangan' ? 'sisa' : $p.' %' }}</td></tr>
                        @endforeach
                    </table>
                    <p class="text-muted small mb-0">Persentase ini masih contoh dari konfigurasi aplikasi dan harus disesuaikan dengan AD/ART koperasi sebelum dipakai. Bagian jasa anggota dibagi menurut saldo simpanan setiap anggota di akhir tahun.</p>
                </div>
            </div>
        </div>
    </div>

    <h2 class="h6">Tahun yang sudah ditutup</h2>
    <div class="table-responsive">
        <table class="table table-sm table-hover bg-white align-middle">
            <thead class="table-light"><tr><th>Tahun</th><th class="text-end">Laba bersih (Rp)</th><th class="text-end">SHU dibagi (Rp)</th><th>Ditutup oleh</th><th>Waktu</th><th></th></tr></thead>
            <tbody>
                @forelse ($periode as $p)
                    <tr>
                        <td>{{ $p->year }}</td>
                        <td class="text-end">{{ number_format($p->laba_bersih, 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($p->shu_dibagi, 2, ',', '.') }}</td>
                        <td>{{ $penutup[$p->closed_by] ?? '-' }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($p->closed_at)->format('d/m/Y H:i') }}</td>
                        <td class="text-end"><a href="{{ route('tutup-buku.tampil', [$organisasi->id, $p->year]) }}" class="btn btn-sm btn-outline-primary">Rincian</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Belum ada tahun buku yang ditutup.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
