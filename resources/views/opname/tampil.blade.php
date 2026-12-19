@extends('layouts.app')

@section('judul', 'Stok Opname')

@php($angka = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, ',', '.'), '0'), ','))

@section('konten')
    <div class="mb-2"><a href="{{ route('opname.daftar', $organisasi->id) }}" class="small">&larr; Kembali ke daftar opname</a></div>
    <div class="d-flex justify-content-between align-items-center mb-1">
        <h1 class="kp-judul mb-0">Opname {{ $opname->gudang }}</h1>
        @if ($opname->status === 'draft')
            <span class="badge bg-warning text-dark">Sedang berjalan</span>
        @else
            <span class="badge bg-success">Selesai</span>
        @endif
    </div>
    <p class="text-muted">
        Dimulai {{ \Illuminate\Support\Carbon::parse($opname->created_at)->format('d/m/Y H:i') }}
        @if ($opname->finalized_at) · selesai {{ \Illuminate\Support\Carbon::parse($opname->finalized_at)->format('d/m/Y H:i') }} @endif
    </p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('opname')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    @php($draft = $opname->status === 'draft')

    <form method="POST" action="{{ route('opname.hitung', [$organisasi->id, $opname->id]) }}">
        @csrf
        <div class="table-responsive mb-3">
            <table class="table table-sm bg-white align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Kode</th><th>Barang</th><th>Batch</th><th>Kedaluwarsa</th><th class="text-end">Saldo sistem</th>
                        <th style="width: 10rem">Hitungan fisik</th>
                        @unless ($draft) <th class="text-end">Selisih</th> @endunless
                    </tr>
                </thead>
                <tbody>
                    @forelse ($barang as $b)
                        <tr>
                            <td>{{ $b->code }}</td>
                            <td>{{ $b->name }}</td>
                            <td>{{ $b->batch_code ?? '-' }}</td>
                            <td>{{ $b->expiry_date ? \Illuminate\Support\Carbon::parse($b->expiry_date)->format('d/m/Y') : '-' }}</td>
                            <td class="text-end">{{ $angka($b->system_quantity) }}</td>
                            <td>
                                @if ($draft)
                                    <input type="number" name="hitung[{{ $b->id }}]" class="form-control form-control-sm" min="0" step="0.001" value="{{ old('hitung.'.$b->id, $b->counted_quantity !== null ? (float) $b->counted_quantity : '') }}">
                                @else
                                    {{ $angka($b->counted_quantity) }}
                                @endif
                            </td>
                            @unless ($draft)
                                <td class="text-end {{ (float) $b->difference < 0 ? 'text-danger' : ((float) $b->difference > 0 ? 'text-success' : '') }}">{{ (float) $b->difference > 0 ? '+' : '' }}{{ $angka($b->difference) }}</td>
                            @endunless
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-muted">Gudang ini belum pernah menerima barang, sehingga tidak ada yang dihitung.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($draft && $barang->isNotEmpty())
            <button class="btn btn-outline-primary btn-sm">Simpan hitungan</button>
        @endif
    </form>

    @if ($draft && $barang->isNotEmpty())
        <form method="POST" action="{{ route('opname.selesai', [$organisasi->id, $opname->id]) }}" class="mt-3" onsubmit="return confirm('Selesaikan opname? Selisih akan dicatat sebagai koreksi stok dan opname tidak bisa diubah lagi.');">
            @csrf
            <button class="btn btn-primary">Selesaikan opname</button>
            <span class="text-muted small ms-2">Simpan hitungan dulu. Semua barang harus sudah dihitung.</span>
        </form>
    @endif
@endsection
