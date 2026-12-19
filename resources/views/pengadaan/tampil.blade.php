@extends('layouts.app')

@section('judul', 'Pesanan Pembelian')

@section('konten')
    <div class="mb-2"><a href="{{ route('pengadaan.daftar', $organisasi->id) }}" class="small">&larr; Kembali ke daftar pesanan</a></div>
    <div class="d-flex justify-content-between align-items-center mb-1">
        <h1 class="kp-judul mb-0">Pesanan ke {{ $pesanan->pemasok }}</h1>
        <span class="badge {{ $status[$pesanan->status][1] ?? 'bg-secondary' }}">{{ $status[$pesanan->status][0] ?? $pesanan->status }}</span>
    </div>
    <p class="text-muted">Dibuat {{ \Illuminate\Support\Carbon::parse($pesanan->created_at)->format('d/m/Y H:i') }} · No. {{ substr($pesanan->id, 0, 8) }}</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @foreach (['terima', 'batal'] as $kunci)
        @error($kunci)
            <div class="alert alert-danger">{{ $message }}</div>
        @enderror
    @endforeach

    @php($bisaTerima = in_array($pesanan->status, ['dipesan', 'sebagian'], true))

    <form method="POST" action="{{ route('pengadaan.terima', [$organisasi->id, $pesanan->id]) }}">
        @csrf
        <div class="table-responsive mb-3">
            <table class="table table-sm bg-white align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Kode</th><th>Barang</th><th class="text-end">Dipesan</th><th class="text-end">Diterima</th><th class="text-end">Harga beli (Rp)</th>
                        @if ($bisaTerima)
                            <th style="width: 8rem">Terima sekarang</th><th style="width: 9rem">Kode batch</th><th style="width: 10rem">Kedaluwarsa</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($barang as $b)
                        @php($sisa = (float) $b->quantity_ordered - (float) $b->quantity_received)
                        <tr>
                            <td>{{ $b->code }}</td>
                            <td>{{ $b->name }}</td>
                            <td class="text-end">{{ rtrim(rtrim(number_format($b->quantity_ordered, 3, ',', '.'), '0'), ',') }}</td>
                            <td class="text-end">{{ rtrim(rtrim(number_format($b->quantity_received, 3, ',', '.'), '0'), ',') }}</td>
                            <td class="text-end">{{ number_format($b->unit_cost, 2, ',', '.') }}</td>
                            @if ($bisaTerima)
                                <td><input type="number" name="terima[{{ $b->id }}][jumlah]" class="form-control form-control-sm" min="0" max="{{ $sisa }}" step="0.001" value="{{ old('terima.'.$b->id.'.jumlah') }}" @disabled($sisa <= 0)></td>
                                <td><input type="text" name="terima[{{ $b->id }}][kode_batch]" class="form-control form-control-sm" maxlength="50" value="{{ old('terima.'.$b->id.'.kode_batch') }}" @disabled($sisa <= 0)></td>
                                <td><input type="date" name="terima[{{ $b->id }}][kedaluwarsa]" class="form-control form-control-sm" value="{{ old('terima.'.$b->id.'.kedaluwarsa') }}" @disabled($sisa <= 0)></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($bisaTerima)
            @if ($gudang->isEmpty())
                <p class="text-danger">Koperasi ini belum memiliki gudang induk, sehingga barang belum bisa diterima.</p>
            @else
                <div class="row g-2 align-items-end mb-2">
                    <div class="col-md-4">
                        <label class="form-label" for="gudang_id">Terima di gudang</label>
                        <select id="gudang_id" name="gudang_id" class="form-select" required>
                            @foreach ($gudang as $g)
                                <option value="{{ $g->id }}">{{ $g->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary w-100">Catat penerimaan</button>
                    </div>
                </div>
                <p class="text-muted small">Penerimaan boleh sebagian. Barang yang diterima menambah stok gudang induk dan utang ke pemasok sebesar nilai belinya.</p>
            @endif
        @endif
    </form>

    @if ($pesanan->status === 'dipesan')
        <form method="POST" action="{{ route('pengadaan.batal', [$organisasi->id, $pesanan->id]) }}" class="mt-3" onsubmit="return confirm('Batalkan pesanan ini?');">
            @csrf
            <button class="btn btn-sm btn-outline-danger">Batalkan pesanan</button>
        </form>
    @endif
@endsection
