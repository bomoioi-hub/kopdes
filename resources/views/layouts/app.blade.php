<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Beranda') - KOPDES POS</title>
    <link rel="preload" href="{{ asset('fonts/source-sans-3-latin-400-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/kopdes.css') }}" rel="stylesheet">
    @yield('gaya')
</head>
<body>
@php
    $kelompokMenu = $kelompokMenu ?? [];
    $jejakPengguna = $jejakPengguna ?? ['peran' => null, 'jejak' => []];
    $sekarang = url()->current();
    $aktif = fn (string $url) => $sekarang === $url || str_starts_with($sekarang, $url.'/');
@endphp
<div class="kp-kerangka">
    <input type="checkbox" id="kp-saklar-menu" class="kp-saklar-menu" aria-hidden="true" tabindex="-1">
    <label for="kp-saklar-menu" class="kp-tirai" aria-hidden="true"></label>

    <div class="kp-samping-kolom">
    <aside class="kp-samping" aria-label="Navigasi utama">
        <a class="kp-merek-baris" href="{{ route('dashboard') }}">
            <span class="kp-merek" aria-hidden="true">K</span>
            <span>KOPDES POS</span>
        </a>

        <nav>
            <ul class="kp-nav mt-3">
                <li>
                    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'aktif' : '' }}"
                       @if (request()->routeIs('dashboard')) aria-current="page" @endif>
                        <x-ikon nama="house"/>
                        <span>Beranda</span>
                    </a>
                </li>
            </ul>

            @foreach ($kelompokMenu as $kelompok)
                <div class="kp-nav-judul">{{ $kelompok['judul'] }}</div>
                <ul class="kp-nav">
                    @foreach ($kelompok['butir'] as $item)
                        <li>
                            <a href="{{ $item['url'] }}" class="{{ $aktif($item['url']) ? 'aktif' : '' }}"
                               @if ($aktif($item['url'])) aria-current="page" @endif>
                                <x-ikon :nama="$item['ikon']"/>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>

        <div class="kp-samping-kaki">Waktu ditampilkan dalam WIB</div>
    </aside>
    </div>

    <div class="kp-utama-area">
        <header class="kp-atas">
            <label for="kp-saklar-menu" class="kp-tombol-teks kp-buka-menu" role="button" aria-label="Buka menu">
                <x-ikon nama="menu"/>
            </label>

            @if ($jejakPengguna['jejak'] !== [])
                <ol class="kp-jejak" aria-label="Tingkat organisasi Anda">
                    @foreach ($jejakPengguna['jejak'] as $tingkat)
                        <li>{{ $tingkat }}</li>
                    @endforeach
                </ol>
            @endif

            <div class="kp-pengguna">
                @auth
                    <span><span class="kp-nama-pengguna">{{ auth()->user()->name }}</span>
                        @if ($jejakPengguna['peran'] && $jejakPengguna['peran'] !== auth()->user()->name)
                            <span class="kp-peran">· {{ $jejakPengguna['peran'] }}</span>
                        @endif
                    </span>
                @endauth
                <form method="POST" action="{{ url('/keluar') }}" class="m-0">
                    @csrf
                    <button type="submit" class="kp-tombol-teks">
                        <x-ikon nama="log-out" :ukuran="16"/>
                        <span>Keluar</span>
                    </button>
                </form>
            </div>
        </header>

        <main class="kp-isi">
            @yield('konten')
        </main>
    </div>
</div>
</body>
</html>
