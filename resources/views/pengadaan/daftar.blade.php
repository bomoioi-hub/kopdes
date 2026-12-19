@extends('layouts.app')

@section('judul', 'Pengadaan')

@section('konten')
    <h1 class="kp-judul mb-1">Pengadaan</h1>
    <p class="text-muted">{{ $organisasi->name }}. Pesanan pembelian ke pemasok dan penerimaan barangnya ke gudang induk.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @foreach (['pesanan', 'pemasok'] as $kunci)
        @error($kunci)
            <div class="alert alert-danger">{{ $message }}</div>
        @enderror
    @endforeach

    <h2 class="h6">Pesanan pembelian</h2>
    <div class="table-responsive mb-4">
        <table class="table table-sm table-hover bg-white align-middle">
            <thead class="table-light">
                <tr><th>Tanggal</th><th>Pemasok</th><th>Status</th><th class="text-end">Jenis barang</th><th class="text-end">Nilai pesanan (Rp)</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($pesanan as $po)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($po->created_at)->format('d/m/Y') }}</td>
                        <td>{{ $po->pemasok }}</td>
                        <td><span class="badge {{ $status[$po->status][1] ?? 'bg-secondary' }}">{{ $status[$po->status][0] ?? $po->status }}</span></td>
                        <td class="text-end">{{ $po->jumlah_barang }}</td>
                        <td class="text-end">{{ number_format($po->nilai, 2, ',', '.') }}</td>
                        <td class="text-end"><a href="{{ route('pengadaan.tampil', [$organisasi->id, $po->id]) }}" class="btn btn-sm btn-outline-primary">Buka</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Belum ada pesanan pembelian.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h6">Buat pesanan pembelian</h2>
            @if ($pemasok->isEmpty())
                <p class="text-muted mb-0">Tambahkan pemasok terlebih dahulu di bagian bawah halaman ini.</p>
            @elseif ($produk->isEmpty())
                <p class="text-muted mb-0">Koperasi ini belum memiliki data barang.</p>
            @else
                <p class="text-muted small">Isi jumlah dan harga beli per satuan hanya untuk barang yang dipesan. Baris yang dikosongkan tidak ikut dipesan.</p>
                <form method="POST" action="{{ route('pengadaan.simpan', $organisasi->id) }}">
                    @csrf
                    <div class="mb-3" style="max-width: 24rem">
                        <label class="form-label" for="supplier_id">Pemasok</label>
                        <select id="supplier_id" name="supplier_id" class="form-select" required>
                            @foreach ($pemasok as $p)
                                <option value="{{ $p->id }}" @selected(old('supplier_id') === $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead class="table-light"><tr><th>Kode</th><th>Barang</th><th style="width: 10rem">Jumlah</th><th style="width: 12rem">Harga beli (Rp)</th></tr></thead>
                            <tbody>
                                @foreach ($produk as $p)
                                    <tr>
                                        <td>{{ $p->code }}</td>
                                        <td>{{ $p->name }}</td>
                                        <td><input type="number" name="barang[{{ $p->id }}][jumlah]" class="form-control form-control-sm" min="0" step="0.001" value="{{ old('barang.'.$p->id.'.jumlah') }}"></td>
                                        <td><input type="number" name="barang[{{ $p->id }}][harga]" class="form-control form-control-sm" min="0" step="0.01" value="{{ old('barang.'.$p->id.'.harga') }}"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button class="btn btn-primary btn-sm">Buat pesanan</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h2 class="h6">Pemasok</h2>
            <ul class="list-unstyled small mb-3">
                @forelse ($pemasok as $p)
                    <li>{{ $p->name }} @if ($p->phone) <span class="text-muted">· {{ $p->phone }}</span> @endif</li>
                @empty
                    <li class="text-muted">Belum ada pemasok.</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('pengadaan.pemasok', $organisasi->id) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-5">
                    <label class="form-label" for="nama">Nama pemasok baru</label>
                    <input type="text" id="nama" name="nama" class="form-control" maxlength="150" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="telepon">Telepon</label>
                    <input type="text" id="telepon" name="telepon" class="form-control" maxlength="30">
                </div>
                <div class="col-md-3">
                    <button class="btn btn-outline-primary w-100">Tambah pemasok</button>
                </div>
            </form>
        </div>
    </div>
@endsection
