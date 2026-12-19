@extends('layouts.app')

@section('judul', 'Surat Jalan')

@section('konten')
    <div class="mb-2"><a href="{{ route('distribusi.daftar', $organisasi->id) }}" class="small">&larr; Kembali ke daftar surat jalan</a></div>
    <div class="d-flex justify-content-between align-items-center mb-1">
        <h1 class="kp-judul mb-0">Surat Jalan No. {{ strtoupper(substr($surat->id, 0, 8)) }}</h1>
        @if ($surat->status === 'diterima')
            <span class="badge bg-success">Diterima</span>
        @else
            <span class="badge bg-warning text-dark">Dalam pengiriman</span>
        @endif
    </div>
    <p class="text-muted">
        Dari {{ $surat->dari }} ke {{ $surat->unit }} ({{ $surat->ke }}) · dikirim {{ \Illuminate\Support\Carbon::parse($surat->shipped_at)->format('d/m/Y H:i') }}
        @if ($surat->received_at) · diterima {{ \Illuminate\Support\Carbon::parse($surat->received_at)->format('d/m/Y H:i') }} @endif
    </p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('terima')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="table-responsive mb-3">
        <table class="table table-sm bg-white align-middle">
            <thead class="table-light"><tr><th>Kode</th><th>Barang</th><th>Batch</th><th>Kedaluwarsa</th><th class="text-end">Jumlah</th></tr></thead>
            <tbody>
                @foreach ($barang as $b)
                    <tr>
                        <td>{{ $b->code }}</td>
                        <td>{{ $b->name }}</td>
                        <td>{{ $b->batch_code ?? '-' }}</td>
                        <td>{{ $b->expiry_date ? \Illuminate\Support\Carbon::parse($b->expiry_date)->format('d/m/Y') : '-' }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($b->quantity, 3, ',', '.'), '0'), ',') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($peran === 'unit' && $surat->status === 'dikirim')
        <form method="POST" action="{{ route('distribusi.terima', [$organisasi->id, $surat->id]) }}" onsubmit="return confirm('Catat bahwa semua barang di surat jalan ini sudah diterima?');">
            @csrf
            <button class="btn btn-primary">Catat penerimaan</button>
        </form>
    @endif
@endsection
