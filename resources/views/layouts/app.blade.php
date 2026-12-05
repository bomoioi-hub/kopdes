<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Beranda') - KOPDES POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    @yield('gaya')
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-primary mb-4">
    <div class="container">
        <a class="navbar-brand" href="{{ route('dashboard') }}">KOPDES POS</a>
        <form method="POST" action="{{ url('/keluar') }}">
            @csrf
            <button type="submit" class="btn btn-outline-light btn-sm">Keluar</button>
        </form>
    </div>
</nav>
<div class="container">
    @if (! empty($menu))
        <ul class="nav nav-pills mb-4">
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">Beranda</a>
            </li>
            @foreach ($menu as $item)
                <li class="nav-item">
                    <a class="nav-link {{ url()->current() === $item['url'] || str_starts_with(url()->current(), $item['url'] . '/') ? 'active' : '' }}"
                       href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                </li>
            @endforeach
        </ul>
    @endif

    @yield('konten')
</div>
</body>
</html>
