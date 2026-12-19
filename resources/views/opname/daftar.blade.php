@extends('layouts.app')

@section('judul', 'Stok Opname')

@section('konten')
    <h1 class="kp-judul mb-1">Stok Opname</h1>
    <p class="text-muted">{{ $organisasi->name }}. Penghitungan fisik barang di gudang unit. Selisih antara hitungan dan saldo sistem dicatat sebagai koreksi stok saat opname diselesaikan.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('opname')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h6">Mulai opname baru</h2>
            @if ($gudang->isEmpty())
                <p class="text-muted mb-0">Unit ini belum memiliki gudang.</p>
            @else
                <form method="POST" action="{{ route('opname.mulai', $organisasi->id) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-5">
                        <label class="form-label" for="gudang_id">Gudang</label>
                        <select id="gudang_id" name="gudang_id" class="form-select" required>
                            @foreach ($gudang as $g)
                                <option value="{{ $g->id }}">{{ $g->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary w-100">Mulai opname</button>
                    </div>
                </form>
                <p class="text-muted small mt-2 mb-0">Satu gudang hanya boleh punya satu opname yang belum selesai.</p>
            @endif
        </div>
    </div>

    <h2 class="h6">Riwayat opname</h2>
    <div class="table-responsive">
        <table class="table table-sm table-hover bg-white align-middle">
            <thead class="table-light"><tr><th>Dimulai</th><th>Gudang</th><th>Status</th><th class="text-end">Barang</th><th class="text-end">Barang berselisih</th><th></th></tr></thead>
            <tbody>
                @forelse ($opname as $o)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($o->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ $o->gudang }}</td>
                        <td>
                            @if ($o->status === 'draft')
                                <span class="badge bg-warning text-dark">Sedang berjalan</span>
                            @else
                                <span class="badge bg-success">Selesai</span>
                            @endif
                        </td>
                        <td class="text-end">{{ $o->jumlah_barang }}</td>
                        <td class="text-end">{{ $o->status === 'draft' ? '-' : $o->barang_selisih }}</td>
                        <td class="text-end"><a href="{{ route('opname.tampil', [$organisasi->id, $o->id]) }}" class="btn btn-sm btn-outline-primary">Buka</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Belum ada opname.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
