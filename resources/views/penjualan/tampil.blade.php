@extends('layouts.app')

@section('judul', 'Penjualan')

@php($angka = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ','))

@section('konten')
    <div class="mb-2"><a href="{{ route('penjualan.daftar', $organisasi->id) }}" class="small">&larr; Kembali ke daftar penjualan</a></div>
    <div class="d-flex justify-content-between align-items-center mb-1">
        <h1 class="kp-judul mb-0">Penjualan No. {{ strtoupper(substr($penjualan->id, 0, 8)) }}</h1>
        <span class="badge {{ $status[$penjualan->status][1] ?? 'bg-secondary' }}">{{ $status[$penjualan->status][0] ?? $penjualan->status }}</span>
    </div>
    <p class="text-muted">{{ $penjualan->unit }} · {{ \Illuminate\Support\Carbon::parse($penjualan->waktu)->format('d/m/Y H:i') }} · kasir {{ $nama[$penjualan->cashier_user_id] ?? '-' }}</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @foreach (['retur', 'alasan', 'batal'] as $kunci)
        @error($kunci)
            <div class="alert alert-danger">{{ $message }}</div>
        @enderror
    @endforeach

    @php($bisaRetur = $peran === 'unit' && $penjualan->status !== 'dibatalkan')

    <form method="POST" action="{{ route('penjualan.retur', [$organisasi->id, $penjualan->id]) }}">
        @csrf
        <div class="table-responsive mb-2">
            <table class="table table-sm bg-white align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Kode</th><th>Barang</th><th class="text-end">Jumlah</th><th class="text-end">Harga (Rp)</th><th class="text-end">Subtotal (Rp)</th><th class="text-end">Sudah diretur</th>
                        @if ($bisaRetur) <th style="width: 9rem">Retur sekarang</th> @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($barang as $b)
                        @php($sisa = (float) $b->quantity - (float) $b->diretur)
                        <tr>
                            <td>{{ $b->code }}</td>
                            <td>{{ $b->name }}</td>
                            <td class="text-end">{{ $angka($b->quantity) }}</td>
                            <td class="text-end">{{ number_format($b->unit_price, 2, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($b->line_total, 2, ',', '.') }}</td>
                            <td class="text-end">{{ $angka($b->diretur) }}</td>
                            @if ($bisaRetur)
                                <td><input type="number" name="retur[{{ $b->id }}]" class="form-control form-control-sm" min="0" max="{{ $sisa }}" step="0.001" value="{{ old('retur.'.$b->id) }}" @disabled($sisa <= 0)></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    @if ((float) $penjualan->discount > 0)
                        <tr><td colspan="4" class="text-end">Diskon</td><td class="text-end">-{{ number_format($penjualan->discount, 2, ',', '.') }}</td><td colspan="{{ $bisaRetur ? 2 : 1 }}"></td></tr>
                    @endif
                    @if ((float) $penjualan->tax > 0)
                        <tr><td colspan="4" class="text-end">PPN</td><td class="text-end">{{ number_format($penjualan->tax, 2, ',', '.') }}</td><td colspan="{{ $bisaRetur ? 2 : 1 }}"></td></tr>
                    @endif
                    <tr><td colspan="4" class="text-end"><strong>Total</strong></td><td class="text-end"><strong>{{ number_format($penjualan->total, 2, ',', '.') }}</strong></td><td colspan="{{ $bisaRetur ? 2 : 1 }}"></td></tr>
                </tfoot>
            </table>
        </div>

        @if ($bisaRetur)
            <div class="row g-2 align-items-end mb-4">
                <div class="col-md-7">
                    <label class="form-label" for="alasan">Alasan retur</label>
                    <input type="text" id="alasan" name="alasan" class="form-control" maxlength="255" value="{{ old('alasan') }}" placeholder="Contoh: kemasan rusak" required>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary w-100">Catat retur</button>
                </div>
                <div class="col-12 text-muted small">Uang yang dikembalikan dihitung sebanding dengan harga setelah diskon dan pajak. Barang kembali ke stok gudang unit.</div>
            </div>
        @endif
    </form>

    @if ($peran === 'induk' && $penjualan->status !== 'dibatalkan')
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h6">Batalkan penjualan</h2>
                <p class="text-muted small">Membatalkan seluruh barang yang belum diretur. Barang kembali ke stok gudang unit. Penjualan tidak dihapus, tetapi ditandai dibatalkan.</p>
                <form method="POST" action="{{ route('penjualan.batal', [$organisasi->id, $penjualan->id]) }}" class="row g-2 align-items-end" onsubmit="return confirm('Batalkan sisa penjualan ini?');">
                    @csrf
                    <div class="col-md-7">
                        <label class="form-label" for="alasan_batal">Alasan pembatalan</label>
                        <input type="text" id="alasan_batal" name="alasan" class="form-control" maxlength="255" required>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-outline-danger w-100">Batalkan</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <h2 class="h6">Riwayat retur dan pembatalan</h2>
    <div class="table-responsive">
        <table class="table table-sm bg-white align-middle">
            <thead class="table-light"><tr><th>Waktu</th><th>Jenis</th><th>Alasan</th><th>Oleh</th><th class="text-end">Uang kembali (Rp)</th></tr></thead>
            <tbody>
                @forelse ($riwayat as $r)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ $r->type === 'pembatalan' ? 'Pembatalan' : 'Retur' }}</td>
                        <td>{{ $r->reason }}</td>
                        <td>{{ $nama[$r->processed_by] ?? '-' }}</td>
                        <td class="text-end">{{ number_format($r->total_refund, 2, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada retur atau pembatalan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
