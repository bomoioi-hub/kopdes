<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tanda Terima Ekspor Paket</title>
    <style>
        body { font-family: Arial, sans-serif; color: #000; margin: 2rem; }
        h1 { font-size: 1.2rem; text-align: center; margin-bottom: 0.2rem; }
        p.sub { text-align: center; color: #555; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 1.5rem; }
        th, td { text-align: left; padding: 0.3rem 0.5rem; border-bottom: 1px solid #ccc; vertical-align: top; }
        th { width: 30%; }
        .mono { font-family: monospace; font-size: 0.85rem; word-break: break-all; }
        .catatan { font-size: 0.8rem; color: #555; margin-top: 2rem; }
        @media print { body { margin: 1cm; } }
    </style>
</head>
<body>
    <h1>Tanda Terima Ekspor Paket Penjualan</h1>
    <p class="sub">KOPDES POS</p>

    <table>
        <tbody>
            <tr><th>Nomor paket</th><td class="mono">{{ $id }}</td></tr>
            <tr><th>Unit</th><td>{{ $unit }}</td></tr>
            <tr><th>Pengirim</th><td>{{ $pengirim ?? 'Tidak diketahui' }}</td></tr>
            <tr><th>Penerima</th><td>{{ $penerima ?? 'Tidak diketahui' }}</td></tr>
            <tr><th>Waktu ekspor</th><td>{{ $waktu }}</td></tr>
            <tr><th>Jumlah penjualan</th><td>{{ $jumlah }}</td></tr>
            <tr><th>Total nilai</th><td>Rp {{ number_format($total, 0, ',', '.') }}</td></tr>
            <tr><th>Checksum berkas (SHA-256)</th><td class="mono">{{ $checksum }}</td></tr>
            <tr><th>Berkas paket</th><td class="mono">{{ $berkas }}</td></tr>
        </tbody>
    </table>

    <p class="catatan">Tanda terima ini mencatat bahwa paket dengan checksum di atas telah dibuat dan siap dikirim ke kantor pusat. Penjualan dalam paket baru dinyatakan diterima setelah kantor pusat mengimpor paket dan mencetak tanda terimanya sendiri.</p>
</body>
</html>
