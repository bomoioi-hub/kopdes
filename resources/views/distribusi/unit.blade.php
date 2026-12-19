@extends('layouts.app')

@section('judul', 'Distribusi')

@section('konten')
    <h1 class="kp-judul mb-1">Penerimaan Barang</h1>
    <p class="text-muted">{{ $organisasi->name }}. Surat jalan dari koperasi induk yang ditujukan ke unit ini. Periksa barang yang datang, lalu catat penerimaannya agar stok unit bertambah.</p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @include('distribusi._daftar-surat')
@endsection
