<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - KOPDES POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-primary mb-4">
    <div class="container">
        <span class="navbar-brand">KOPDES POS</span>
        <form method="POST" action="{{ url('/keluar') }}">
            @csrf
            <button type="submit" class="btn btn-outline-light btn-sm">Keluar</button>
        </form>
    </div>
</nav>
<div class="container">
    <h1 class="h4">Selamat datang, {{ auth()->user()->name }}</h1>
    <p class="text-muted">Halaman ini masih kosong. Menu sesuai peran akan ditambahkan pada tahap berikutnya.</p>
</div>
</body>
</html>
