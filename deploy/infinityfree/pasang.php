<?php

/*
 | Halaman pemasang sekali pakai KOPDES POS untuk InfinityFree.
 |
 | Hosting ini tidak menyediakan perintah artisan, sehingga dua langkah yang memerlukan kata sandi dilakukan di sini
 | oleh pemilik situs sendiri: (1) menyimpan kata sandi MySQL ke .env dan ke kredensial terenkripsi database regional,
 | (2) menetapkan kata sandi akun demo. Tombol "Selesai" menghapus berkas ini.
 |
 | Jangan mengunggah berkas ini dengan nama pasang.php. Ganti namanya dengan nama acak (bangun-paket.sh melakukannya)
 | dan sesuaikan pengecualian di .htaccess, supaya alamatnya tidak bisa ditebak selama berkas ini masih ada di server.
 */

declare(strict_types=1);

$akar = __DIR__;
session_name('kopdes_pasang');
session_start();

if (empty($_SESSION['nonce'])) {
    $_SESSION['nonce'] = bin2hex(random_bytes(16));
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function cekNonce(): void
{
    if (! hash_equals($_SESSION['nonce'] ?? '', (string) ($_POST['nonce'] ?? ''))) {
        http_response_code(400);
        exit('Sesi formulir tidak cocok. Muat ulang halaman lalu coba lagi.');
    }
}

function bacaEnv(string $berkas): array
{
    $hasil = [];
    foreach (file($berkas, FILE_IGNORE_NEW_LINES) ?: [] as $baris) {
        if (preg_match('/^([A-Z0-9_]+)=(.*)$/', $baris, $m)) {
            $hasil[$m[1]] = trim($m[2], '"');
        }
    }

    return $hasil;
}

function aturEnv(string $berkas, array $nilai): bool
{
    $isi = (string) file_get_contents($berkas);
    foreach ($nilai as $kunci => $v) {
        $baris = $kunci.'="'.str_replace(['\\', '"'], ['\\\\', '\\"'], $v).'"';
        $isi = preg_match('/^'.$kunci.'=.*$/m', $isi)
            ? preg_replace('/^'.$kunci.'=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $baris), $isi)
            : rtrim($isi)."\n".$baris."\n";
    }

    return file_put_contents($berkas, $isi) !== false;
}

function pdo(array $env, string $database, string $sandi): PDO
{
    return new PDO(
        "mysql:host={$env['KOPDES_NATIONAL_DB_HOST']};port={$env['KOPDES_NATIONAL_DB_PORT']};dbname={$database};charset=utf8mb4",
        $env['KOPDES_NATIONAL_DB_USERNAME'],
        $sandi,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]
    );
}

$berkasEnv = $akar.'/.env';
$env = bacaEnv($berkasEnv);
$pesan = [];
$galat = [];
// Nama database regional Sumatera Utara (provinsi 12) di akun hosting. Isi lewat KOPDES_DEMO_REGIONAL_DB di .env.
$dbRegional = (string) ($env['KOPDES_DEMO_REGIONAL_DB'] ?? '');

// Diagnosa singkat lingkungan hosting.
$diagnosa = [
    'Versi PHP' => PHP_VERSION.(version_compare(PHP_VERSION, '8.3.0', '>=') ? ' (cukup)' : ' (TERLALU LAMA, perlu 8.3+)'),
    'Ekstensi pdo_mysql' => extension_loaded('pdo_mysql') ? 'ada' : 'TIDAK ADA',
    'Ekstensi mbstring' => extension_loaded('mbstring') ? 'ada' : 'TIDAK ADA',
    'Ekstensi pdo_sqlite (kasir unit)' => extension_loaded('pdo_sqlite') ? 'ada' : 'TIDAK ADA (layar Kasir Unit tidak bisa dipakai)',
    'Database kasir lokal' => is_writable((string) (bacaEnv($akar.'/.env')['KOPDES_LOCAL_DB_PATH'] ?? '')) ? 'ada dan bisa ditulis' : 'TIDAK ditemukan atau tidak bisa ditulis',
    'Ekstensi sodium' => extension_loaded('sodium') ? 'ada' : 'tidak ada (hanya dipakai fitur paket flashdisk)',
    'HTTPS terdeteksi PHP' => ((! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'ya' : 'tidak').
        ' · X-Forwarded-Proto: '.($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '-'),
    'Folder storage bisa ditulis' => is_writable($akar.'/storage/framework/sessions') ? 'ya' : 'TIDAK',
    'Berkas .env bisa ditulis' => is_writable($berkasEnv) ? 'ya' : 'TIDAK',
];

$aksi = $_POST['aksi'] ?? '';

if ($aksi === 'mysql') {
    cekNonce();
    $sandi = (string) ($_POST['sandi_mysql'] ?? '');

    try {
        $nasional = pdo($env, $env['KOPDES_NATIONAL_DB_DATABASE'], $sandi);
        $regional = pdo($env, $dbRegional, $sandi);

        // Impor data demo bila diminta. Dump memakai DROP TABLE IF EXISTS, jadi aman diulang untuk mengembalikan demo.
        if (! empty($_POST['impor'])) {
            foreach (['01-nasional.sql.gz' => $nasional, '02-regional-sumut.sql.gz' => $regional] as $berkas => $koneksi) {
                $sql = @gzdecode((string) @file_get_contents($akar.'/storage/app/pasang/'.$berkas));
                if ($sql === false || $sql === '') {
                    throw new RuntimeException("Berkas dump {$berkas} tidak ditemukan di storage/app/pasang.");
                }
                $jumlah = 0;
                foreach (preg_split('/;\s*\n/', $sql) as $perintah) {
                    if (trim($perintah) !== '') {
                        $koneksi->exec($perintah);
                        $jumlah++;
                    }
                }
                $pesan[] = "Impor {$berkas} selesai ({$jumlah} perintah).";
            }
        }

        $regional->query('SELECT COUNT(*) FROM sales')->fetchColumn();

        $jumlahAkun = (int) $nasional->query('SELECT COUNT(*) FROM users')->fetchColumn();

        if (! aturEnv($berkasEnv, ['DB_PASSWORD' => $sandi, 'KOPDES_NATIONAL_DB_PASSWORD' => $sandi])) {
            throw new RuntimeException('Berkas .env tidak bisa ditulis.');
        }

        // Kredensial regional dienkripsi dengan APP_KEY, sama seperti perintah kopdes:daftar-regional.
        require $akar.'/vendor/autoload.php';
        $kunci = (string) $env['APP_KEY'];
        $kunci = str_starts_with($kunci, 'base64:') ? base64_decode(substr($kunci, 7)) : $kunci;
        $enkripsi = new Illuminate\Encryption\Encrypter($kunci, 'aes-256-cbc');
        $blob = $enkripsi->encryptString(json_encode([
            'driver' => 'mysql',
            'host' => $env['KOPDES_NATIONAL_DB_HOST'],
            'port' => $env['KOPDES_NATIONAL_DB_PORT'],
            'database' => $dbRegional,
            'username' => $env['KOPDES_NATIONAL_DB_USERNAME'],
            'password' => $sandi,
        ]));

        $ubah = $nasional->prepare(
            "UPDATE regional_database_credentials c JOIN regional_databases r ON r.id = c.regional_database_id
             SET c.encrypted_credentials = ?, c.updated_at = NOW() WHERE r.province_code = '12'"
        );
        $ubah->execute([$blob]);

        foreach (glob($akar.'/bootstrap/cache/config.php') ?: [] as $f) {
            @unlink($f);
        }

        $_SESSION['mysql_ok'] = true;
        $pesan[] = "Koneksi MySQL berhasil ({$jumlahAkun} akun ditemukan). Kata sandi tersimpan di .env dan kredensial regional sudah dienkripsi.";
    } catch (Throwable $t) {
        $galat[] = 'Gagal: '.$t->getMessage().' Pastikan kata sandi MySQL benar dan kotak impor dicentang pada pemasangan pertama.';
    }
}

if ($aksi === 'akun') {
    cekNonce();

    try {
        $env = bacaEnv($berkasEnv);
        $nasional = pdo($env, $env['KOPDES_NATIONAL_DB_DATABASE'], (string) ($env['KOPDES_NATIONAL_DB_PASSWORD'] ?? ''));
        $id = (int) ($_POST['akun'] ?? 0);
        $sandi = (string) ($_POST['sandi'] ?? '');
        $ulang = (string) ($_POST['sandi_ulang'] ?? '');

        $email = $nasional->prepare('SELECT email FROM users WHERE id = ?');
        $email->execute([$id]);
        $email = (string) $email->fetchColumn();

        if ($email === '') {
            throw new RuntimeException('Akun tidak ditemukan.');
        }
        if ($sandi !== $ulang) {
            throw new RuntimeException('Kedua isian kata sandi tidak sama.');
        }

        require_once $akar.'/vendor/autoload.php';
        $masalah = (new App\Services\KebijakanSandiService)->masalah($sandi, $email);
        if ($masalah !== []) {
            throw new RuntimeException(implode(' ', $masalah));
        }

        $nasional->prepare('UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?')
            ->execute([password_hash($sandi, PASSWORD_BCRYPT, ['cost' => 12]), $id]);

        $pesan[] = "Kata sandi untuk {$email} sudah ditetapkan.";
    } catch (Throwable $t) {
        $galat[] = $t->getMessage();
    }
}

if ($aksi === 'selesai') {
    cekNonce();
    session_destroy();
    foreach (glob($akar.'/storage/app/pasang/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($akar.'/storage/app/pasang');
    $terhapus = @unlink(__FILE__);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Pemasangan selesai</title><body style="font-family:sans-serif;max-width:40rem;margin:3rem auto">';
    echo $terhapus
        ? '<h1>Pemasangan selesai</h1><p>Halaman pemasang sudah dihapus dari server.</p>'
        : '<h1>Hampir selesai</h1><p><b>Halaman pemasang gagal menghapus dirinya.</b> Hapus berkas '.e(basename(__FILE__)).' lewat FileZilla.</p>';
    echo '<p><a href="/">Buka KOPDES POS</a></p></body>';
    exit;
}

$akun = [];
if (! empty($_SESSION['mysql_ok'])) {
    try {
        $env = bacaEnv($berkasEnv);
        $nasional = pdo($env, $env['KOPDES_NATIONAL_DB_DATABASE'], (string) ($env['KOPDES_NATIONAL_DB_PASSWORD'] ?? ''));
        $akun = $nasional->query(
            'SELECT u.id, u.name, u.email, GROUP_CONCAT(r.label ORDER BY r.label SEPARATOR ", ") AS peran
             FROM users u LEFT JOIN user_roles ur ON ur.user_id = u.id LEFT JOIN roles r ON r.id = ur.role_id
             GROUP BY u.id, u.name, u.email ORDER BY u.id'
        )->fetchAll(PDO::FETCH_OBJ);
    } catch (Throwable $t) {
        $galat[] = $t->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Pemasang KOPDES POS</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 46rem; margin: 2rem auto; padding: 0 1rem; color: #1f2937; }
        h1 { font-size: 1.4rem; } h2 { font-size: 1.1rem; margin-top: 2rem; }
        .kartu { border: 1px solid #d1d5db; border-radius: .6rem; padding: 1rem 1.2rem; margin: 1rem 0; }
        .ok { background: #ecfdf5; border-color: #10b981; } .galat { background: #fef2f2; border-color: #ef4444; }
        label { display: block; margin: .6rem 0 .2rem; font-weight: 600; }
        input, select { width: 100%; padding: .5rem; border: 1px solid #9ca3af; border-radius: .4rem; box-sizing: border-box; }
        button { margin-top: .9rem; padding: .55rem 1.1rem; border: 0; border-radius: .4rem; background: #0f766e; color: #fff; font-weight: 600; cursor: pointer; }
        button.bahaya { background: #b91c1c; }
        table { border-collapse: collapse; width: 100%; font-size: .9rem; } td, th { text-align: left; padding: .3rem .4rem; border-bottom: 1px solid #e5e7eb; }
        small { color: #6b7280; }
    </style>
</head>
<body>
<h1>Pemasang KOPDES POS · <?= e($_SERVER['HTTP_HOST'] ?? '') ?></h1>
<p><small>Halaman sekali pakai. Kata sandi yang Anda ketik di sini hanya dikirim ke server ini dan tidak ditampilkan kembali.</small></p>

<?php foreach ($pesan as $p): ?><div class="kartu ok"><?= e($p) ?></div><?php endforeach; ?>
<?php foreach ($galat as $g): ?><div class="kartu galat"><?= e($g) ?></div><?php endforeach; ?>

<div class="kartu">
    <b>Diagnosa server</b>
    <table><?php foreach ($diagnosa as $k => $v): ?><tr><th><?= e($k) ?></th><td><?= e($v) ?></td></tr><?php endforeach; ?></table>
</div>

<h2>Langkah 1 · Kata sandi MySQL</h2>
<div class="kartu">
    <p>Salin <b>MySQL Password</b> dari panel InfinityFree (MySQL Databases, ikon salin di sebelah bintang-bintang), lalu tempel di bawah. Data demo untuk database <code><?= e($env['KOPDES_NATIONAL_DB_DATABASE'] ?? '') ?></code> dan <code><?= e($dbRegional) ?></code> diimpor otomatis bila kotak impor dicentang.</p>
    <form method="post" autocomplete="off">
        <input type="hidden" name="nonce" value="<?= e($_SESSION['nonce']) ?>">
        <input type="hidden" name="aksi" value="mysql">
        <label for="sandi_mysql">MySQL Password</label>
        <input type="password" id="sandi_mysql" name="sandi_mysql" required>
        <label style="font-weight:400"><input type="checkbox" name="impor" value="1" style="width:auto" <?= empty($_SESSION['mysql_ok']) ? 'checked' : '' ?>> Impor (atau kembalikan) data demo ke kedua database. Data lama di kedua database akan diganti.</label>
        <button>Uji dan simpan</button>
        <?php if (! empty($_SESSION['mysql_ok'])): ?><small> Langkah ini sudah berhasil.</small><?php endif; ?>
    </form>
</div>

<h2>Langkah 2 · Kata sandi akun demo</h2>
<div class="kartu">
    <?php if ($akun === []): ?>
        <p><small>Selesaikan langkah 1 terlebih dahulu.</small></p>
    <?php else: ?>
        <p>Semua akun demo awalnya tidak bisa dipakai masuk. Tetapkan kata sandi untuk akun yang ingin dipakai, satu per satu. Minimal 12 karakter, memuat huruf dan angka, dan tidak memuat bagian dari email.</p>
        <table>
            <tr><th>Akun</th><th>Email</th><th>Peran</th></tr>
            <?php foreach ($akun as $a): ?><tr><td><?= e($a->name) ?></td><td><?= e($a->email) ?></td><td><?= e($a->peran) ?></td></tr><?php endforeach; ?>
        </table>
        <form method="post" autocomplete="off">
            <input type="hidden" name="nonce" value="<?= e($_SESSION['nonce']) ?>">
            <input type="hidden" name="aksi" value="akun">
            <label for="akun">Akun</label>
            <select id="akun" name="akun"><?php foreach ($akun as $a): ?><option value="<?= (int) $a->id ?>"><?= e($a->name.' · '.$a->email) ?></option><?php endforeach; ?></select>
            <label for="sandi">Kata sandi baru</label>
            <input type="password" id="sandi" name="sandi" autocomplete="new-password" required>
            <label for="sandi_ulang">Ulangi kata sandi</label>
            <input type="password" id="sandi_ulang" name="sandi_ulang" autocomplete="new-password" required>
            <button>Tetapkan kata sandi</button>
        </form>
    <?php endif; ?>
</div>

<h2>Langkah 3 · Selesai</h2>
<div class="kartu">
    <p>Setelah semua akun yang diperlukan memiliki kata sandi, tekan tombol di bawah. Halaman ini akan menghapus dirinya sendiri dari server.</p>
    <form method="post" onsubmit="return confirm('Hapus halaman pemasang sekarang?');">
        <input type="hidden" name="nonce" value="<?= e($_SESSION['nonce']) ?>">
        <input type="hidden" name="aksi" value="selesai">
        <button class="bahaya">Selesai dan hapus pemasang</button>
    </form>
</div>
</body>
</html>
