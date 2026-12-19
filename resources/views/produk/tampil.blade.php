@extends('layouts.app')

@section('judul', $produk->name)

@section('konten')
    <div class="mb-2"><a href="{{ route('produk.daftar', $organisasi->id) }}" class="small">&larr; Kembali ke daftar produk</a></div>
    <h1 class="kp-judul mb-1">{{ $produk->name }}</h1>
    <p class="text-muted">Kode {{ $produk->code }} · {{ $produk->kategori ?? 'tanpa kategori' }} · satuan {{ $produk->satuan ?? '-' }}</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @foreach (['harga', 'berlaku_dari', 'barcode'] as $kunci)
        @error($kunci)
            <div class="alert alert-danger">{{ $message }}</div>
        @enderror
    @endforeach

    <div class="row g-4 align-items-start">
        <div class="col-lg-7">
            <div class="card mb-4">
                <div class="card-body">
                    <h2 class="h6">Tetapkan harga jual baru</h2>
                    <form method="POST" action="{{ route('produk.harga', [$organisasi->id, $produk->id]) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-5">
                            <label class="form-label" for="harga">Harga (Rp)</label>
                            <input type="number" id="harga" name="harga" class="form-control" min="0" step="0.01" value="{{ old('harga') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="berlaku_dari">Berlaku mulai</label>
                            <input type="date" id="berlaku_dari" name="berlaku_dari" class="form-control" min="{{ $hariIni }}" value="{{ old('berlaku_dari', $hariIni) }}" required>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-primary w-100">Tetapkan</button>
                        </div>
                    </form>
                    <p class="text-muted small mt-2 mb-0">Harga yang ditetapkan untuk tanggal yang sama menggantikan harga sebelumnya pada tanggal itu. Penjualan yang sudah terjadi tidak berubah.</p>
                </div>
            </div>

            <h2 class="h6">Riwayat harga</h2>
            <table class="table table-sm bg-white align-middle">
                <thead class="table-light"><tr><th>Berlaku mulai</th><th class="text-end">Harga (Rp)</th><th>Ditetapkan</th><th></th></tr></thead>
                <tbody>
                    @php($aktifDitandai = false)
                    @forelse ($riwayatHarga as $h)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($h->effective_from)->format('d/m/Y') }}</td>
                            <td class="text-end">{{ number_format($h->price, 2, ',', '.') }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($h->created_at)->format('d/m/Y H:i') }}</td>
                            <td>
                                @if ($h->effective_from > $hariIni)
                                    <span class="badge bg-info text-dark">Terjadwal</span>
                                @elseif (! $aktifDitandai)
                                    <span class="badge bg-success">Berlaku</span>
                                    @php($aktifDitandai = true)
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">Belum ada harga.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Barcode</h2>
                    <p class="small mb-2">{{ $barcode->join(', ') ?: 'Belum ada barcode.' }}</p>
                    <form method="POST" action="{{ route('produk.barcode', [$organisasi->id, $produk->id]) }}" class="d-flex gap-2">
                        @csrf
                        <input type="text" name="barcode" class="form-control form-control-sm" maxlength="50" placeholder="Barcode baru" required>
                        <button class="btn btn-sm btn-outline-primary">Tambah</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
