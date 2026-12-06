@extends('layouts.app')

@section('judul', 'Kunci Manajer')

@section('konten')
    <h1 class="kp-judul mb-3">Kunci Manajer</h1>
    <p class="text-muted">Kunci aktif di organisasi ini, beserta jadwal rotasinya. Masa berlaku {{ $masaBerlaku }} hari, dengan peringatan {{ $peringatan }} hari sebelum jatuh tempo. Kunci yang jatuh tempo tidak dicabut otomatis. Penggantian dilakukan lewat serah terima fisik, lalu dicatat di bagian bukti penyerahan.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('cabut')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror
    @error('bukti')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="list-group bg-white mb-4">
        @forelse ($manajer as $m)
            <div class="list-group-item d-flex justify-content-between align-items-center">
                <span>
                    {{ $m['nama'] }}
                    <span class="text-muted small ms-2">jatuh tempo {{ $m['jatuh_tempo'] }}</span>
                    @if ($m['status'] === 'jatuh_tempo')
                        <span class="badge bg-danger ms-1">Jatuh tempo</span>
                    @elseif ($m['status'] === 'akan_jatuh_tempo')
                        <span class="badge bg-warning text-dark ms-1">{{ $m['hari_tersisa'] }} hari lagi</span>
                    @endif
                </span>
                <form method="POST" action="{{ route('kunci.cabut', $organisasi) }}" onsubmit="return confirm('Cabut kunci manajer ini?');">
                    @csrf
                    <input type="hidden" name="user_id" value="{{ $m['user_id'] }}">
                    <button class="btn btn-sm btn-outline-danger">Cabut kunci</button>
                </form>
            </div>
        @empty
            <div class="list-group-item text-muted">Tidak ada kunci aktif di organisasi ini.</div>
        @endforelse
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h6">Catat penyerahan atau pengembalian perangkat</h2>
            <form method="POST" action="{{ route('kunci.bukti', $organisasi) }}" class="row g-2">
                @csrf
                <div class="col-md-4">
                    <select name="user_id" class="form-select" required>
                        @foreach ($manajer as $m)
                            <option value="{{ $m['user_id'] }}">{{ $m['nama'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="jenis" class="form-select" required>
                        <option value="terbit">Penyerahan</option>
                        <option value="kembali">Pengembalian</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <input type="text" name="nomor_berita" class="form-control" placeholder="Nomor berita acara" maxlength="100" required>
                </div>
                <div class="col-md-3">
                    <input type="date" name="tanggal" class="form-control" required>
                </div>
                <div class="col-12">
                    <input type="text" name="catatan" class="form-control" placeholder="Catatan (opsional)" maxlength="500">
                </div>
                <div class="col-12">
                    <button class="btn btn-primary btn-sm">Catat</button>
                </div>
            </form>
        </div>
    </div>

    <h2 class="h6">Bukti penyerahan terakhir</h2>
    <div class="list-group bg-white">
        @forelse ($bukti as $b)
            <div class="list-group-item">
                {{ $b->tanggal }} · {{ $b->jenis === 'terbit' ? 'Penyerahan' : 'Pengembalian' }} · {{ $b->nama }} · Berita acara {{ $b->nomor_berita }}
                @if ($b->catatan)<div class="small text-muted">{{ $b->catatan }}</div>@endif
            </div>
        @empty
            <div class="list-group-item text-muted">Belum ada bukti penyerahan yang dicatat.</div>
        @endforelse
    </div>
@endsection
