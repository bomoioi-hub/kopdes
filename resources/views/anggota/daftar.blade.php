@extends('layouts.app')

@section('judul', 'Anggota & Simpanan')

@section('konten')
    <h1 class="kp-judul mb-1">Anggota & Simpanan</h1>
    <p class="text-muted">{{ $organisasi->name }}. Daftar anggota yang terdaftar di unit ini beserta saldo simpanannya.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @error('anggota')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror

    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card card-body"><small class="text-muted">Anggota aktif</small><span class="h5">{{ number_format($aktif, 0, ',', '.') }}</span></div></div>
        <div class="col-md-4"><div class="card card-body"><small class="text-muted">Anggota terdaftar</small><span class="h5">{{ number_format($anggota->count(), 0, ',', '.') }}</span></div></div>
        <div class="col-md-4"><div class="card card-body"><small class="text-muted">Total simpanan (Rp)</small><span class="h5">{{ number_format($totalSimpanan, 2, ',', '.') }}</span></div></div>
    </div>

    <div class="table-responsive mb-4">
        <table class="table table-sm table-hover bg-white align-middle">
            <thead class="table-light">
                <tr>
                    <th>No. anggota</th>
                    <th>Nama</th>
                    <th>Status</th>
                    <th class="text-end">Pokok</th>
                    <th class="text-end">Wajib</th>
                    <th class="text-end">Sukarela</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($anggota as $a)
                    <tr>
                        <td>{{ $a->member_number }}</td>
                        <td>{{ $a->name }}</td>
                        <td>
                            @if ($a->status === 'aktif')
                                <span class="badge bg-success">Aktif</span>
                            @else
                                <span class="badge bg-secondary">Nonaktif</span>
                            @endif
                        </td>
                        <td class="text-end">{{ number_format($a->pokok, 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($a->wajib, 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($a->sukarela, 2, ',', '.') }}</td>
                        <td class="text-end"><a href="{{ route('anggota.tampil', [$organisasi->id, $a->id]) }}" class="btn btn-sm btn-outline-primary">Buka</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Belum ada anggota di unit ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-body">
            <h2 class="h6">Daftarkan anggota baru</h2>
            <p class="text-muted small">Nomor anggota dibuat otomatis secara berurutan untuk seluruh koperasi induk.</p>
            <form method="POST" action="{{ route('anggota.simpan', $organisasi->id) }}" class="row g-2">
                @csrf
                <div class="col-md-4">
                    <label class="form-label" for="nama">Nama lengkap</label>
                    <input type="text" id="nama" name="nama" class="form-control" maxlength="150" value="{{ old('nama') }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="telepon">Telepon</label>
                    <input type="text" id="telepon" name="telepon" class="form-control" maxlength="30" value="{{ old('telepon') }}">
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="alamat">Alamat</label>
                    <input type="text" id="alamat" name="alamat" class="form-control" maxlength="500" value="{{ old('alamat') }}">
                </div>
                <div class="col-12">
                    <button class="btn btn-primary btn-sm">Daftarkan</button>
                </div>
            </form>
        </div>
    </div>
@endsection
