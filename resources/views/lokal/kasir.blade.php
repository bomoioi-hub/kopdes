@extends('layouts.app')

@section('judul', 'Kasir Unit')

@section('konten')
    <h1 class="kp-judul mb-1">Kasir Unit</h1>
    <p class="text-muted">Penjualan di halaman ini dicatat di komputer unit dan tetap bisa dilakukan saat offline. Jumlah yang bisa dijual dibatasi sisa jatah unit.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $pesan)
                <div>{{ $pesan }}</div>
            @endforeach
        </div>
    @endif

    <div class="card card-body mb-4">
        <p class="mb-2">Penjualan yang belum terkirim ke pusat: <strong>{{ $tertunda }}</strong>.
            @if ($galat)
                <span class="text-danger">Penjualan terakhir yang ditahan: {{ $galat }}</span>
            @endif
        </p>
        <div class="d-flex gap-2 flex-wrap">
            <form method="POST" action="{{ route('lokal.kasir.segarkan') }}">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">Perbarui data dari pusat</button>
            </form>
            <form method="POST" action="{{ route('lokal.kasir.sinkron') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm" {{ $tertunda === 0 ? 'disabled' : '' }}>Kirim penjualan tertunda</button>
            </form>
        </div>
        <small class="text-muted mt-2">Kedua tombol hanya bisa berhasil saat terhubung ke database regional.</small>
    </div>

    @if ($produk->isEmpty())
        <div class="alert alert-warning">Belum ada produk di komputer ini. Lakukan pembaruan data dari pusat saat terhubung.</div>
    @else
        <form method="POST" action="{{ route('lokal.kasir.jual') }}" class="card card-body shadow-sm">
            @csrf
            <input type="hidden" name="kunci" value="{{ $kunci }}">

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Produk</th>
                            <th class="text-end">Harga (Rp)</th>
                            <th class="text-end">Sisa jatah</th>
                            <th style="width: 140px;">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($produk as $p)
                            <tr>
                                <td>{{ $p['name'] }}</td>
                                <td class="text-end">{{ number_format($p['unit_price'], 2, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($p['sisa'], 3, ',', '.') }}</td>
                                <td>
                                    <input type="number" step="any" min="0" max="{{ max($p['sisa'], 0) }}"
                                           name="jumlah[{{ $p['id'] }}]" value="{{ old('jumlah.'.$p['id']) }}"
                                           class="form-control form-control-sm" {{ $p['sisa'] <= 0 ? 'disabled' : '' }}>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="row g-2 align-items-end">
                @if ($bisaDiskon)
                    <div class="col-md-2">
                        <label for="diskon" class="form-label">Diskon (Rp)</label>
                        <input type="number" step="any" min="0" id="diskon" name="diskon" value="{{ old('diskon', 0) }}" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label for="alasan_diskon" class="form-label">Alasan diskon</label>
                        <input type="text" id="alasan_diskon" name="alasan_diskon" value="{{ old('alasan_diskon') }}" maxlength="255" class="form-control" placeholder="Wajib jika ada diskon">
                    </div>
                @endif
                <div class="col-md-2">
                    <label for="metode" class="form-label">Pembayaran</label>
                    <select id="metode" name="metode" class="form-select">
                        <option value="tunai" @selected(old('metode', 'tunai') === 'tunai')>Tunai</option>
                        <option value="transfer" @selected(old('metode') === 'transfer')>Transfer</option>
                        <option value="qris" @selected(old('metode') === 'qris')>QRIS</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="penyedia" class="form-label">Bank / penyedia</label>
                    <input type="text" id="penyedia" name="penyedia" value="{{ old('penyedia') }}" maxlength="100" class="form-control" placeholder="Wajib untuk transfer/QRIS">
                </div>
                <div class="col-md-2">
                    <label for="tunai" class="form-label">Uang tunai (Rp)</label>
                    <input type="number" step="any" min="0" id="tunai" name="tunai" value="{{ old('tunai') }}" class="form-control" placeholder="Hanya untuk tunai">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary">Catat penjualan</button>
                </div>
            </div>
        </form>
    @endif
@endsection
