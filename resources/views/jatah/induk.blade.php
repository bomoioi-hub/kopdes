@extends('layouts.app')

@section('judul', 'Jatah Stok')

@php($angka = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ','))

@section('konten')
    <h1 class="kp-judul mb-1">Jatah Stok Unit</h1>
    <p class="text-muted">{{ $organisasi->name }}. Jatah berjalan adalah jumlah yang boleh dijual unit saat offline. Batas adalah plafon tertinggi yang boleh dicapai jatah. Unit menaikkan jatahnya lewat pengajuan yang harus disetujui di sini.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('jatah')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <h2 class="h6">Pengajuan menunggu keputusan</h2>
    <div class="table-responsive mb-4">
        <table class="table table-sm bg-white align-middle">
            <thead class="table-light"><tr><th>Diajukan</th><th>Unit</th><th>Barang</th><th class="text-end">Tambahan</th><th>Pengaju</th><th></th></tr></thead>
            <tbody>
                @forelse ($menunggu as $p)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($p->diajukan)->format('d/m/Y H:i') }}</td>
                        <td>{{ $p->unit }}</td>
                        <td>{{ $p->produk }}</td>
                        <td class="text-end">{{ $angka($p->tambahan) }}</td>
                        <td>{{ $p->pengaju }}</td>
                        <td class="text-end text-nowrap">
                            <form method="POST" action="{{ route('jatah.putuskan', [$organisasi->id, $p->id]) }}" class="d-inline">
                                @csrf
                                <input type="hidden" name="keputusan" value="setuju">
                                <button class="btn btn-sm btn-primary">Setujui</button>
                            </form>
                            <form method="POST" action="{{ route('jatah.putuskan', [$organisasi->id, $p->id]) }}" class="d-inline" onsubmit="return confirm('Tolak pengajuan ini?');">
                                @csrf
                                <input type="hidden" name="keputusan" value="tolak">
                                <button class="btn btn-sm btn-outline-danger">Tolak</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Tidak ada pengajuan yang menunggu.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="h6">Batas jatah per unit</h2>
    @if ($unit->isEmpty())
        <p class="text-muted">Koperasi ini belum memiliki unit.</p>
    @else
        <ul class="nav nav-tabs mb-0">
            @foreach ($unit as $u)
                <li class="nav-item">
                    <a class="nav-link {{ $u->id === $unitDipilih->id ? 'active' : '' }}" href="{{ route('jatah.daftar', [$organisasi->id, 'unit' => $u->id]) }}">{{ $u->name }}</a>
                </li>
            @endforeach
        </ul>
        <div class="table-responsive mb-4">
            <table class="table table-sm bg-white align-middle">
                <thead class="table-light"><tr><th>Kode</th><th>Barang</th><th class="text-end">Jatah berjalan</th><th class="text-end">Batas</th><th style="width: 16rem">Batas baru</th></tr></thead>
                <tbody>
                    @foreach ($produk as $p)
                        @php($a = $alokasi[$p->id] ?? null)
                        <tr>
                            <td>{{ $p->code }}</td>
                            <td>{{ $p->name }}</td>
                            <td class="text-end">{{ $angka($a->allocated_quantity ?? 0) }}</td>
                            <td class="text-end">{{ $a ? $angka($a->ceiling_quantity) : 'Belum ditetapkan' }}</td>
                            <td>
                                <form method="POST" action="{{ route('jatah.batas', $organisasi->id) }}" class="d-flex gap-2">
                                    @csrf
                                    <input type="hidden" name="unit_id" value="{{ $unitDipilih->id }}">
                                    <input type="hidden" name="product_id" value="{{ $p->id }}">
                                    <input type="number" name="batas" class="form-control form-control-sm" min="{{ (float) ($a->allocated_quantity ?? 0) }}" step="0.001" required>
                                    <button class="btn btn-sm btn-outline-primary">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 class="h6">Keputusan terakhir</h2>
    <div class="table-responsive">
        <table class="table table-sm bg-white align-middle">
            <thead class="table-light"><tr><th>Diputuskan</th><th>Unit</th><th>Barang</th><th class="text-end">Tambahan</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($riwayat as $p)
                    <tr>
                        <td>{{ $p->diputuskan ? \Illuminate\Support\Carbon::parse($p->diputuskan)->format('d/m/Y H:i') : '-' }}</td>
                        <td>{{ $p->unit }}</td>
                        <td>{{ $p->produk }}</td>
                        <td class="text-end">{{ $angka($p->tambahan) }}</td>
                        <td>@include('jatah._status', ['status' => $p->status])</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada keputusan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
