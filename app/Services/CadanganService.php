<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Membuat cadangan seluruh database KOPDES: database nasional, setiap database regional yang terdaftar, dan
 * salinan database lokal SQLite. Setiap berkas dicatat dengan SHA-256 di manifest.json, sehingga kerusakan
 * atau penggantian berkas bisa dideteksi sebelum pemulihan.
 *
 * Cadangan yang gagal di tengah jalan dihapus seluruhnya. Dengan begitu, folder yang ada selalu berarti
 * cadangan yang lengkap.
 */
class CadanganService
{
    public const NAMA_MANIFEST = 'manifest.json';

    public function __construct(private RegionalDatabaseManager $regional) {}

    /**
     * @return array{folder: string, berkas: array<int, array{nama: string, bytes: int, sha256: string}>}
     */
    public function buat(string $folderInduk, ?Carbon $sekarang = null): array
    {
        $sekarang ??= now();
        $folder = rtrim($folderInduk, '/').'/'.$sekarang->format('Ymd-His');

        File::makeDirectory($folder, 0700, true);

        try {
            $berkas = [$this->dumpMariaDb('kopdes_national', $folder)];

            foreach (DB::connection('kopdes_national')->table('regional_databases')->where('status', '!=', 'nonaktif')->orderBy('id')->get(['province_code', 'connection_name']) as $r) {
                $koneksi = $this->regional->connectionFor($r->province_code);
                $berkas[] = $this->dumpMariaDb($koneksi, $folder);
            }

            $berkas[] = $this->salinSqlite($folder);

            File::put($folder.'/'.self::NAMA_MANIFEST, json_encode([
                'dibuat_pada' => $sekarang->toIso8601String(),
                'berkas' => $berkas,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            File::deleteDirectory($folder);

            throw $e;
        }

        return ['folder' => $folder, 'berkas' => $berkas];
    }

    /**
     * Memeriksa setiap berkas terhadap manifest. Mengembalikan daftar masalah; kosong berarti cadangan utuh.
     *
     * @return array<int, string>
     */
    public function verifikasi(string $folder): array
    {
        $manifest = $folder.'/'.self::NAMA_MANIFEST;

        if (! File::exists($manifest)) {
            return ['Manifest tidak ditemukan, cadangan ini tidak bisa diverifikasi.'];
        }

        $data = json_decode((string) File::get($manifest), true);

        if (! is_array($data) || ! isset($data['berkas']) || ! is_array($data['berkas'])) {
            return ['Manifest rusak atau tidak dapat dibaca.'];
        }

        $masalah = [];

        foreach ($data['berkas'] as $b) {
            $path = $folder.'/'.$b['nama'];

            if (! File::exists($path)) {
                $masalah[] = "Berkas {$b['nama']} hilang.";

                continue;
            }

            if (hash_file('sha256', $path) !== $b['sha256'] || filesize($path) !== (int) $b['bytes']) {
                $masalah[] = "Berkas {$b['nama']} tidak cocok dengan manifest.";
            }
        }

        return $masalah;
    }

    /**
     * Menghapus cadangan yang lebih tua dari batas hari. Hanya folder yang punya manifest yang disentuh, supaya
     * folder lain di dalam tujuan cadangan tidak pernah ikut terhapus.
     *
     * @return array<int, string> nama folder yang dihapus
     */
    public function bersihkan(string $folderInduk, int $simpanHari, Carbon $sekarang): array
    {
        $dihapus = [];

        foreach (File::directories($folderInduk) as $folder) {
            $manifest = $folder.'/'.self::NAMA_MANIFEST;

            if (! File::exists($manifest)) {
                continue;
            }

            $dibuat = Carbon::parse(json_decode((string) File::get($manifest), true)['dibuat_pada'] ?? 'now');

            if ($dibuat->lt($sekarang->copy()->subDays($simpanHari))) {
                File::deleteDirectory($folder);
                $dihapus[] = basename($folder);
            }
        }

        return $dihapus;
    }

    /**
     * Kredensial dibaca dari konfigurasi koneksi dan dikirim lewat variabel lingkungan, bukan argumen perintah,
     * sehingga kata sandi tidak tampil di daftar proses.
     *
     * @return array{nama: string, bytes: int, sha256: string}
     */
    private function dumpMariaDb(string $namaKoneksi, string $folder): array
    {
        $cfg = config("database.connections.{$namaKoneksi}");

        if (! is_array($cfg) || ! in_array($cfg['driver'] ?? null, ['mariadb', 'mysql'], true)) {
            throw new RuntimeException("Koneksi {$namaKoneksi} bukan database MariaDB.");
        }

        $nama = $namaKoneksi.'.sql.gz';
        $path = $folder.'/'.$nama;
        $gz = gzopen($path, 'wb9');

        $proses = new Process([
            (string) config('kopdes.cadangan.dump_binary', 'mariadb-dump'),
            '--single-transaction',
            '--routines',
            '--triggers',
            '--host='.$cfg['host'],
            '--port='.$cfg['port'],
            '--user='.$cfg['username'],
            (string) $cfg['database'],
        ], null, ['MYSQL_PWD' => (string) $cfg['password']], null, 3600);

        $proses->run(function (string $type, string $buffer) use ($gz) {
            if ($type === Process::OUT) {
                gzwrite($gz, $buffer);
            }
        });
        gzclose($gz);

        if (! $proses->isSuccessful()) {
            @unlink($path);

            throw new RuntimeException("Cadangan {$namaKoneksi} gagal: ".trim($proses->getErrorOutput()));
        }

        return $this->catatBerkas($nama, $path);
    }

    /**
     * @return array{nama: string, bytes: int, sha256: string}
     */
    private function salinSqlite(string $folder): array
    {
        $sumber = (string) config('database.connections.kopdes_local.database');

        if ($sumber === '' || $sumber === ':memory:' || ! File::exists($sumber)) {
            throw new RuntimeException('Database lokal SQLite tidak ditemukan untuk dicadangkan.');
        }

        $nama = 'kopdes_local.sqlite';
        File::copy($sumber, $folder.'/'.$nama);

        return $this->catatBerkas($nama, $folder.'/'.$nama);
    }

    /**
     * @return array{nama: string, bytes: int, sha256: string}
     */
    private function catatBerkas(string $nama, string $path): array
    {
        return ['nama' => $nama, 'bytes' => (int) filesize($path), 'sha256' => hash_file('sha256', $path)];
    }
}
