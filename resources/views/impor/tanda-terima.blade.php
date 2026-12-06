@extends('layouts.app')

@section('judul', 'Tanda Terima Paket')

@section('gaya')
    <style>
        @media print {
            .no-print, nav, .nav-pills { display: none !important; }
            body { background: #fff !important; }
            .container { max-width: 100% !important; }
        }
    </style>
@endsection

@section('konten')
    <div class="no-print d-flex justify-content-between mb-3">
        <a href="{{ route('impor.daftar', request()->route('organisasi')) }}" class="btn btn-outline-secondary btn-sm">Kembali</a>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Cetak</button>
    </div>

    <div class="bg-white p-4 border">
        <h1 class="kp-judul text-center mb-1">Tanda Terima Paket Penjualan</h1>
        <p class="text-center text-muted mb-4">KOPDES POS</p>

        <table class="table table-sm mb-4">
            <tbody>
                <tr><th style="width: 30%">Nomor paket</th><td>{{ $paket->id }}</td></tr>
                <tr><th>Koperasi</th><td>{{ $koperasi }}</td></tr>
                <tr><th>Unit</th><td>{{ $unit }}</td></tr>
                <tr><th>Pengirim</th><td>{{ $pengirim ?? 'Tidak diketahui' }}</td></tr>
                <tr><th>Diterima</th><td>{{ $paket->diterima_at }}</td></tr>
                <tr><th>Status</th><td>{{ $paket->status }}</td></tr>
                <tr><th>Jumlah penjualan</th><td>{{ $paket->jumlah_penjualan }}</td></tr>
                <tr><th>Total nilai</th><td>Rp {{ number_format($total, 0, ',', '.') }}</td></tr>
                <tr><th>Checksum (SHA-256)</th><td class="font-monospace small">{{ $paket->checksum }}</td></tr>
            </tbody>
        </table>

        <h2 class="h6">Rincian penjualan</h2>
        <table class="table table-sm table-bordered">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Kunci penjualan</th>
                    <th>Waktu transaksi</th>
                    <th class="text-end">Total</th>
                    <th class="text-end">Bayar</th>
                    <th class="text-end">Kembalian</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($penjualan as $i => $j)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td class="font-monospace small">{{ $j['kunci'] }}</td>
                        <td>{{ $j['waktu'] }}</td>
                        <td class="text-end">{{ number_format($j['total'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($j['bayar'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($j['kembalian'], 0, ',', '.') }}</td>
                        <td>{{ $j['status'] }}@if ($j['galat']) <span class="text-danger small">({{ $j['galat'] }})</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="small text-muted mt-4 mb-0">Dicetak pada {{ $dicetak }}. Tanda terima ini menyatakan bahwa paket dengan checksum di atas telah diterima dan diverifikasi oleh kantor pusat.</p>
    </div>
@endsection
