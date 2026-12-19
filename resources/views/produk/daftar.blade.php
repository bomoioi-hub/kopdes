@extends('layouts.app')

@section('judul', 'Produk & Harga')

@section('konten')
    <h1 class="kp-judul mb-1">Produk & Harga</h1>
    <p class="text-muted">{{ $organisasi->name }}. Daftar barang koperasi beserta harga jual yang berlaku hari ini. Unit menerima perubahan harga setelah memperbarui data dari pusat di layar kasir.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @foreach (['produk', 'kategori'] as $kunci)
        @error($kunci)
            <div class="alert alert-danger">{{ $message }}</div>
        @enderror
    @endforeach

    <div class="table-responsive mb-4">
        <table class="table table-sm table-hover bg-white align-middle">
            <thead class="table-light">
                <tr><th>Kode</th><th>Barang</th><th>Kategori</th><th>Satuan</th><th class="text-end">Harga berlaku (Rp)</th><th>Perubahan terjadwal</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($produk as $p)
                    <tr>
                        <td>{{ $p->code }}</td>
                        <td>{{ $p->name }} @if ($p->status !== 'aktif') <span class="badge bg-secondary">Nonaktif</span> @endif</td>
                        <td>{{ $p->kategori ?? '-' }}</td>
                        <td>{{ $p->satuan ?? '-' }}</td>
                        <td class="text-end">{{ $harga[$p->id] !== null ? number_format($harga[$p->id], 2, ',', '.') : 'Belum ada' }}</td>
                        <td>
                            @if ($hargaBerikut[$p->id])
                                Rp {{ number_format($hargaBerikut[$p->id]->price, 2, ',', '.') }} mulai {{ \Illuminate\Support\Carbon::parse($hargaBerikut[$p->id]->effective_from)->format('d/m/Y') }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-end"><a href="{{ route('produk.tampil', [$organisasi->id, $p->id]) }}" class="btn btn-sm btn-outline-primary">Buka</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Belum ada produk.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="row g-4 align-items-start">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Tambah produk</h2>
                    <form method="POST" action="{{ route('produk.simpan', $organisasi->id) }}" class="row g-2">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label" for="kode">Kode</label>
                            <input type="text" id="kode" name="kode" class="form-control" maxlength="50" value="{{ old('kode') }}" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="nama">Nama barang</label>
                            <input type="text" id="nama" name="nama" class="form-control" maxlength="150" value="{{ old('nama') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="kategori_id">Kategori</label>
                            <select id="kategori_id" name="kategori_id" class="form-select">
                                <option value="">Tanpa kategori</option>
                                @foreach ($kategori as $c)
                                    <option value="{{ $c->id }}" @selected((string) old('kategori_id') === (string) $c->id)>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="satuan">Satuan dasar</label>
                            <input type="text" id="satuan" name="satuan" class="form-control" maxlength="20" value="{{ old('satuan', 'pcs') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="harga">Harga jual (Rp)</label>
                            <input type="number" id="harga" name="harga" class="form-control" min="0" step="0.01" value="{{ old('harga') }}" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="barcode">Barcode</label>
                            <input type="text" id="barcode" name="barcode" class="form-control" maxlength="50" placeholder="Opsional" value="{{ old('barcode') }}">
                        </div>
                        <div class="col-12">
                            <button class="btn btn-primary btn-sm">Tambah produk</button>
                            <span class="text-muted small ms-2">Harga awal berlaku mulai hari ini.</span>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Kategori</h2>
                    <p class="small mb-2">{{ $kategori->pluck('name')->join(', ') ?: 'Belum ada kategori.' }}</p>
                    <form method="POST" action="{{ route('produk.kategori', $organisasi->id) }}" class="d-flex gap-2">
                        @csrf
                        <input type="text" name="nama" class="form-control form-control-sm" maxlength="100" placeholder="Kategori baru" required>
                        <button class="btn btn-sm btn-outline-primary">Tambah</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
