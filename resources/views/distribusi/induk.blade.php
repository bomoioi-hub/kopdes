@extends('layouts.app')

@section('judul', 'Distribusi')

@section('konten')
    <h1 class="kp-judul mb-1">Distribusi</h1>
    <p class="text-muted">{{ $organisasi->name }}. Surat jalan dari gudang induk ke gudang unit. Stok unit bertambah setelah unit mencatat penerimaan.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('kirim')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <h2 class="h6">Surat jalan</h2>
    @include('distribusi._daftar-surat')

    <div class="card">
        <div class="card-body">
            <h2 class="h6">Buat dan kirim surat jalan</h2>
            @if ($gudangInduk->isEmpty() || $gudangUnit->isEmpty())
                <p class="text-muted mb-0">Koperasi ini memerlukan sedikitnya satu gudang induk dan satu gudang unit.</p>
            @else
                <p class="text-muted small">Barang diambil dari batch yang paling cepat kedaluwarsa lebih dulu. Pengiriman ditolak jika stok gudang asal tidak cukup.</p>
                <form method="POST" action="{{ route('distribusi.kirim', $organisasi->id) }}">
                    @csrf
                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label" for="dari_gudang">Dari gudang</label>
                            <select id="dari_gudang" name="dari_gudang" class="form-select" required>
                                @foreach ($gudangInduk as $g)
                                    <option value="{{ $g->id }}" @selected(old('dari_gudang') === $g->id)>{{ $g->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="ke_gudang">Ke gudang unit</label>
                            <select id="ke_gudang" name="ke_gudang" class="form-select" required>
                                @foreach ($gudangUnit as $g)
                                    <option value="{{ $g->id }}" @selected(old('ke_gudang') === $g->id)>{{ $g->unit }} ({{ $g->name }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Kode</th><th>Barang</th>
                                    @foreach ($gudangInduk as $g)
                                        <th class="text-end">Stok {{ $g->name }}</th>
                                    @endforeach
                                    <th style="width: 10rem">Jumlah kirim</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($produk as $p)
                                    <tr>
                                        <td>{{ $p->code }}</td>
                                        <td>{{ $p->name }}</td>
                                        @foreach ($gudangInduk as $g)
                                            <td class="text-end">{{ rtrim(rtrim(number_format($stok[$p->id][$g->id], 3, ',', '.'), '0'), ',') }}</td>
                                        @endforeach
                                        <td><input type="number" name="barang[{{ $p->id }}]" class="form-control form-control-sm" min="0" step="0.001" value="{{ old('barang.'.$p->id) }}"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button class="btn btn-primary btn-sm">Kirim surat jalan</button>
                </form>
            @endif
        </div>
    </div>
@endsection
