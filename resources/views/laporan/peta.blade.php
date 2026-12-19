@extends('layouts.app')

@section('judul', 'Peta Persebaran ' . $namaProvinsi)

@section('konten')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="kp-judul mb-0">Peta Persebaran Koperasi {{ $namaProvinsi ?? $data['provinsi'] }}</h1>
        <a href="{{ route('laporan.regional', $data['provinsi']) }}" class="btn btn-outline-secondary btn-sm">Kembali ke laporan</a>
    </div>
    <p class="text-muted">Hanya koperasi yang sudah memiliki koordinat yang tampil. Peta ini tidak memuat data anggota.</p>

    @if ($data['tanpa_koordinat'] > 0)
        <div class="alert alert-warning">{{ $data['tanpa_koordinat'] }} koperasi belum memiliki koordinat dan belum tampil di peta.</div>
    @endif

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
    <div id="peta" class="rounded border bg-white" style="height: 520px;"></div>

    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        const koperasi = @json($data['koperasi']);
        const peta = L.map('peta').setView([2.0, 99.0], 7);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap',
        }).addTo(peta);

        koperasi.forEach((k) => {
            const isi = document.createElement('div');
            const judul = document.createElement('strong');
            judul.textContent = k.nama;
            const rincian = document.createElement('div');
            rincian.textContent = `Unit: ${k.unit}, anggota aktif: ${k.anggota_aktif}`;
            isi.append(judul, rincian);

            L.marker([k.lintang, k.bujur]).addTo(peta).bindPopup(isi);
        });

        if (koperasi.length > 0) {
            peta.fitBounds(koperasi.map((k) => [k.lintang, k.bujur]));
        }
    </script>
@endsection
