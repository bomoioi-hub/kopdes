@extends('layouts.app')

@section('judul', 'Beranda')

@section('konten')
    <div class="kp-tanggal">{{ now()->locale('id')->translatedFormat('l, j F Y') }}</div>
    <h1 class="kp-judul">Beranda</h1>

    @if (empty($menu))
        <p class="kp-lead">Akun ini belum memiliki menu. Hubungi admin yang memberi peran kepada Anda.</p>
    @else
        <p class="kp-lead">
            Menu yang tampil sesuai izin akun Anda, dikelompokkan menurut alur kerja koperasi.
        </p>

        <div class="kp-kelompok-grid">
            @foreach ($kelompokMenu as $kelompok)
                <section class="kp-kelompok" aria-labelledby="kelompok-{{ $loop->index }}">
                    <h2 id="kelompok-{{ $loop->index }}">{{ $kelompok['judul'] }}</h2>
                    <ul>
                        @foreach ($kelompok['butir'] as $item)
                            <li>
                                <a href="{{ $item['url'] }}">
                                    <x-ikon :nama="$item['ikon']" :ukuran="20"/>
                                    <span>
                                        <span class="kp-label">{{ $item['label'] }}</span>
                                        @if ($item['keterangan'] !== '')
                                            <span class="kp-ket">{{ $item['keterangan'] }}</span>
                                        @endif
                                    </span>
                                    <x-ikon nama="chevron-right" :ukuran="16"/>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif
@endsection
