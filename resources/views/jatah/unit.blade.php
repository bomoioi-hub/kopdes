@extends('layouts.app')

@section('judul', 'Jatah Stok')

@php($angka = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ','))

@section('konten')
    <h1 class="kp-judul mb-1">Jatah Stok</h1>
    <p class="text-muted">{{ $organisasi->name }}. Jatah berjalan adalah jumlah yang boleh dijual unit ini saat offline. Kenaikan jatah bisa diajukan sampai batas yang ditetapkan koperasi induk, dan baru berlaku setelah disetujui.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('jatah')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="table-responsive mb-4">
        <table class="table table-sm bg-white align-middle">
            <thead class="table-light"><tr><th>Kode</th><th>Barang</th><th class="text-end">Jatah berjalan</th><th class="text-end">Batas</th><th class="text-end">Bisa diajukan</th><th style="width: 16rem">Ajukan kenaikan</th></tr></thead>
            <tbody>
                @foreach ($produk as $p)
                    @php($a = $alokasi[$p->id] ?? null)
                    @php($ruang = $a ? max(0, (float) $a->ceiling_quantity - (float) $a->allocated_quantity) : 0)
                    <tr>
                        <td>{{ $p->code }}</td>
                        <td>{{ $p->name }}</td>
                        <td class="text-end">{{ $angka($a->allocated_quantity ?? 0) }}</td>
                        <td class="text-end">{{ $a ? $angka($a->ceiling_quantity) : 'Belum ditetapkan' }}</td>
                        <td class="text-end">{{ $angka($ruang) }}</td>
                        <td>
                            @if ($ruang > 0)
                                <form method="POST" action="{{ route('jatah.ajukan', $organisasi->id) }}" class="d-flex gap-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $p->id }}">
                                    <input type="number" name="tambahan" class="form-control form-control-sm" min="0.001" max="{{ $ruang }}" step="0.001" required>
                                    <button class="btn btn-sm btn-outline-primary">Ajukan</button>
                                </form>
                            @else
                                <span class="text-muted small">Sudah mencapai batas</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h2 class="h6">Pengajuan unit ini</h2>
    <div class="table-responsive">
        <table class="table table-sm bg-white align-middle">
            <thead class="table-light"><tr><th>Diajukan</th><th>Barang</th><th class="text-end">Tambahan</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($pengajuan as $p)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($p->diajukan)->format('d/m/Y H:i') }}</td>
                        <td>{{ $p->produk }}</td>
                        <td class="text-end">{{ $angka($p->tambahan) }}</td>
                        <td>@include('jatah._status', ['status' => $p->status])</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted">Belum ada pengajuan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
