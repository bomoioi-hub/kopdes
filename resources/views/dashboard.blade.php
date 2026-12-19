@extends('layouts.app')

@section('judul', 'Beranda')

@section('konten')
    <h1 class="kp-judul">Selamat datang, {{ auth()->user()->name }}</h1>

    @if (empty($menu))
        <p class="text-muted">Akun ini belum memiliki menu. Hubungi admin yang memberi peran kepada Anda.</p>
    @else
        <p class="text-muted">Pilih menu di atas atau salah satu kartu di bawah ini. Menu yang tampil sesuai izin akun Anda.</p>
        <div class="row g-3">
            @foreach ($menu as $item)
                <div class="col-md-4">
                    <a href="{{ $item['url'] }}" class="card card-body shadow-sm text-decoration-none h-100">
                        <span class="h6 mb-0">{{ $item['label'] }}</span>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
@endsection
