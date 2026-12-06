<?php

namespace App\Console\Commands;

use App\Services\RegionalDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Mendaftarkan database regional sebuah provinsi. Kata sandi database diminta lewat prompt dan disimpan
 * terenkripsi. Pendaftaran dibatalkan jika koneksinya tidak bisa dibuka, sehingga tidak ada pendaftaran
 * yang rusak tersisa di registri.
 */
class DaftarRegionalCommand extends Command
{
    protected $signature = 'kopdes:daftar-regional {provinsi : Kode provinsi, misalnya 12}
        {nama : Nama database regional, misalnya Regional Sumatera Utara}
        {--koneksi= : Nama koneksi, default kopdes_regional_{provinsi}}
        {--host=127.0.0.1}
        {--port=3306}
        {--database= : Nama database MariaDB, default sama dengan nama koneksi}
        {--user= : Nama pengguna database}';

    protected $description = 'Daftarkan database regional sebuah provinsi dengan kredensial terenkripsi';

    public function handle(RegionalDatabaseManager $regional): int
    {
        $provinsi = (string) $this->argument('provinsi');
        $koneksi = (string) ($this->option('koneksi') ?: 'kopdes_regional_'.$provinsi);
        $database = (string) ($this->option('database') ?: $koneksi);

        if (! preg_match('/^kopdes_regional_[a-z0-9_]+$/', $koneksi)) {
            $this->error('Nama koneksi harus berbentuk kopdes_regional_ diikuti huruf kecil, angka, atau garis bawah.');

            return self::FAILURE;
        }

        $nasional = DB::connection('kopdes_national');

        if (! $nasional->table('provinces')->where('code', $provinsi)->exists()) {
            $this->error('Provinsi tidak ditemukan. Impor data wilayah dengan kopdes:impor-wilayah terlebih dahulu.');

            return self::FAILURE;
        }

        if ($nasional->table('regional_databases')->where('connection_name', $koneksi)->exists()) {
            $this->error('Koneksi dengan nama ini sudah terdaftar.');

            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi database regional');

        $kredensial = Crypt::encryptString(json_encode([
            'driver' => 'mysql',
            'host' => (string) $this->option('host'),
            'port' => (string) $this->option('port'),
            'database' => $database,
            'username' => (string) $this->option('user'),
            'password' => $sandi,
        ], JSON_THROW_ON_ERROR));

        try {
            $nasional->transaction(function () use ($nasional, $provinsi, $koneksi, $kredensial, $regional) {
                $id = $nasional->table('regional_databases')->insertGetId([
                    'province_code' => $provinsi,
                    'name' => (string) $this->argument('nama'),
                    'connection_name' => $koneksi,
                    'status' => 'aktif',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $nasional->table('regional_database_credentials')->insert([
                    'regional_database_id' => $id,
                    'encrypted_credentials' => $kredensial,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Koneksi diuji sebelum transaksi selesai. Jika gagal, pendaftaran ikut dibatalkan.
                $uji = $regional->connectionFor($provinsi);
                DB::connection($uji)->getPdo();
            });
        } catch (Throwable $e) {
            $this->error('Pendaftaran dibatalkan karena database regional tidak bisa dihubungi: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Database regional {$koneksi} untuk provinsi {$provinsi} berhasil didaftarkan.");

        return self::SUCCESS;
    }
}
