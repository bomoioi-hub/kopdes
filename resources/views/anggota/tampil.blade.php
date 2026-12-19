@extends('layouts.app')

@section('judul', 'Anggota '.$anggota->member_number)

@section('konten')
    <div class="mb-2"><a href="{{ route('anggota.daftar', $organisasi->id) }}" class="small">&larr; Kembali ke daftar anggota</a></div>
    <div class="d-flex justify-content-between align-items-center mb-1">
        <h1 class="kp-judul mb-0">{{ $anggota->name }}</h1>
        @if ($anggota->status === 'aktif')
            <span class="badge bg-success">Aktif</span>
        @else
            <span class="badge bg-secondary">Nonaktif</span>
        @endif
    </div>
    <p class="text-muted">
        No. anggota {{ $anggota->member_number }} · terdaftar {{ \Illuminate\Support\Carbon::parse($anggota->joined_at)->translatedFormat('d F Y') }}
        @if ($anggota->phone) · {{ $anggota->phone }} @endif
        @if ($anggota->address) · {{ $anggota->address }} @endif
    </p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('simpanan')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror
    @error('anggota')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="row g-3 mb-4">
        @foreach ($jenis as $kode => $label)
            <div class="col-md-3"><div class="card card-body"><small class="text-muted">{{ $label }} (Rp)</small><span class="h5">{{ number_format($saldo[$kode], 2, ',', '.') }}</span></div></div>
        @endforeach
        <div class="col-md-3"><div class="card card-body"><small class="text-muted">Total (Rp)</small><span class="h5">{{ number_format(array_sum($saldo), 2, ',', '.') }}</span></div></div>
    </div>

    @if ($anggota->status === 'aktif')
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h6">Catat simpanan</h2>
                <p class="text-muted small">Simpanan pokok tidak bisa ditarik selama anggota masih terdaftar. Penarikan tidak boleh melebihi saldo jenis simpanan tersebut. Setiap transaksi otomatis dijurnal ke kas.</p>
                <form method="POST" action="{{ route('anggota.simpanan', [$organisasi->id, $anggota->id]) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label" for="jenis">Jenis</label>
                        <select id="jenis" name="jenis" class="form-select" required>
                            @foreach ($jenis as $kode => $label)
                                <option value="{{ $kode }}" @selected(old('jenis') === $kode)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="arah">Transaksi</label>
                        <select id="arah" name="arah" class="form-select" required>
                            <option value="setoran" @selected(old('arah') === 'setoran')>Setoran</option>
                            <option value="penarikan" @selected(old('arah') === 'penarikan')>Penarikan</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="jumlah">Jumlah (Rp)</label>
                        <input type="number" id="jumlah" name="jumlah" class="form-control" min="1" step="0.01" value="{{ old('jumlah') }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="referensi">Referensi</label>
                        <input type="text" id="referensi" name="referensi" class="form-control" maxlength="100" placeholder="Opsional" value="{{ old('referensi') }}">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100">Catat</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <h2 class="h6">Riwayat simpanan</h2>
    <div class="table-responsive mb-4">
        <table class="table table-sm bg-white align-middle">
            <thead class="table-light">
                <tr><th>Waktu</th><th>Jenis</th><th>Transaksi</th><th class="text-end">Jumlah (Rp)</th><th>Referensi</th></tr>
            </thead>
            <tbody>
                @forelse ($riwayat as $r)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ $jenis[$r->jenis] ?? $r->jenis }}</td>
                        <td>{{ $r->amount >= 0 ? 'Setoran' : 'Penarikan' }}</td>
                        <td class="text-end">{{ number_format(abs($r->amount), 2, ',', '.') }}</td>
                        <td>{{ $r->reference }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada transaksi simpanan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($anggota->status === 'aktif')
        <form method="POST" action="{{ route('anggota.nonaktifkan', [$organisasi->id, $anggota->id]) }}" onsubmit="return confirm('Nonaktifkan anggota ini? Anggota nonaktif tidak bisa menerima transaksi simpanan.');">
            @csrf
            <button class="btn btn-sm btn-outline-danger">Nonaktifkan anggota</button>
        </form>
    @endif
@endsection
