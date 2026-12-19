<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Menentukan dan menyiapkan koneksi ke database regional berdasarkan kode provinsi.
 *
 * Aturan keamanan:
 * - Frontend tidak pernah mengirim nama database, host, atau connection string.
 *   Pemanggil hanya memberi kode provinsi, dan kredensial diambil dari registri nasional.
 * - Kredensial disimpan terenkripsi dan hanya dibuka di dalam kelas ini.
 * - Hanya driver yang diizinkan (mysql dan sqlite) yang bisa dipakai.
 * - Nama koneksi harus berbentuk kopdes_regional_<kode>, agar tidak ada nama sembarang
 *   yang masuk ke konfigurasi.
 */
class RegionalDatabaseManager
{
    private const NATIONAL_CONNECTION = 'kopdes_national';

    private const ALLOWED_DRIVERS = ['mysql', 'sqlite'];

    private const CONNECTION_NAME_PATTERN = '/^kopdes_regional_[a-z0-9_]+$/';

    /**
     * Mengembalikan nama koneksi regional untuk provinsi tertentu, setelah konfigurasinya dipasang.
     *
     * @throws RuntimeException jika database regional tidak ditemukan atau tidak aktif
     * @throws InvalidArgumentException jika konfigurasi tidak valid
     */
    public function connectionFor(string $provinceCode): string
    {
        $row = DB::connection(self::NATIONAL_CONNECTION)
            ->table('regional_databases as rd')
            ->join('regional_database_credentials as c', 'c.regional_database_id', '=', 'rd.id')
            ->where('rd.province_code', $provinceCode)
            ->where('rd.status', 'aktif')
            ->select('rd.connection_name', 'c.encrypted_credentials')
            ->first();

        if ($row === null) {
            throw new RuntimeException("Database regional untuk provinsi {$provinceCode} tidak ditemukan atau tidak aktif.");
        }

        $connectionName = $row->connection_name;

        if (! preg_match(self::CONNECTION_NAME_PATTERN, $connectionName)) {
            throw new InvalidArgumentException("Nama koneksi regional tidak valid: {$connectionName}");
        }

        $credentials = json_decode(Crypt::decryptString($row->encrypted_credentials), true);

        if (! is_array($credentials)) {
            throw new InvalidArgumentException('Kredensial database regional tidak dapat dibaca.');
        }

        Config::set("database.connections.{$connectionName}", $this->buildConfig($credentials));
        DB::purge($connectionName);

        return $connectionName;
    }

    /**
     * Hanya mengambil bagian konfigurasi yang diizinkan, sehingga kunci lain tidak ikut masuk.
     */
    private function buildConfig(array $credentials): array
    {
        $driver = $credentials['driver'] ?? null;

        if (! in_array($driver, self::ALLOWED_DRIVERS, true)) {
            throw new InvalidArgumentException("Driver database regional tidak diizinkan: {$driver}");
        }

        if ($driver === 'sqlite') {
            return [
                'driver' => 'sqlite',
                'database' => (string) ($credentials['database'] ?? ':memory:'),
                'prefix' => '',
                'foreign_key_constraints' => true,
            ];
        }

        return [
            'driver' => 'mysql',
            'host' => (string) ($credentials['host'] ?? '127.0.0.1'),
            'port' => (string) ($credentials['port'] ?? '3306'),
            'database' => (string) ($credentials['database'] ?? ''),
            'username' => (string) ($credentials['username'] ?? ''),
            'password' => (string) ($credentials['password'] ?? ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];
    }
}
