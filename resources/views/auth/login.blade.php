<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk - KOPDES POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/kopdes.css') }}" rel="stylesheet">
</head>
<body>
<div class="kp-masuk">
    <section class="kp-masuk-sisi">
        <div class="kp-merek-baris px-0">
            <span class="kp-merek" aria-hidden="true">K</span>
            <span>KOPDES POS</span>
        </div>

        <div>
            <h2>Kasir dan pembukuan Koperasi Desa, dari unit sampai nasional</h2>
            <p>Setiap penjualan di unit tercatat di buku koperasi induknya, lalu terangkum di laporan provinsi dan nasional.</p>

            <ol class="kp-tangga" aria-label="Tingkat organisasi KOPDES">
                <li><span class="kp-no">01</span><span class="kp-nama-tingkat">Nasional</span><span class="kp-tugas">Laporan gabungan</span></li>
                <li><span class="kp-no">02</span><span class="kp-nama-tingkat">Provinsi</span><span class="kp-tugas">Database regional</span></li>
                <li><span class="kp-no">03</span><span class="kp-nama-tingkat">Koperasi induk</span><span class="kp-tugas">Gudang dan buku</span></li>
                <li><span class="kp-no">04</span><span class="kp-nama-tingkat">Unit</span><span class="kp-tugas">Kasir harian</span></li>
            </ol>
        </div>

        <div class="kp-tanggal mb-0">Waktu ditampilkan dalam WIB</div>
    </section>

    <section class="kp-masuk-form">
        <div class="kp-masuk-kartu">
            <h1>Masuk ke KOPDES POS</h1>
            <p class="kp-sub">Gunakan akun yang diberikan admin koperasi Anda.</p>

            <form method="POST" action="{{ url('/masuk') }}">
                @csrf

                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username"
                           class="form-control @error('email') is-invalid @enderror" required autofocus>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Kata sandi</label>
                    <input type="password" id="password" name="password" autocomplete="current-password" class="form-control" required>
                </div>

                <button type="submit" class="btn btn-primary">Masuk</button>
            </form>
        </div>
    </section>
</div>
</body>
</html>
