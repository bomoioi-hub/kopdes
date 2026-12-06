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
    <div class="card kp-masuk-kartu">
        <div class="kp-masuk-kepala">
            <div class="kp-merek">K</div>
            <h1>Masuk ke KOPDES POS</h1>
            <p>Gunakan akun yang diberikan admin koperasi Anda.</p>
        </div>

        <form method="POST" action="{{ url('/masuk') }}">
            @csrf

            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror" required autofocus>
                @error('email')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">Kata sandi</label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>

            <button type="submit" class="btn btn-primary w-100">Masuk</button>
        </form>
    </div>
</div>
</body>
</html>
