<?php

namespace Tests\Feature;

use App\Services\RegionalDatabaseManager;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/**
 * Menguji pengelola database regional. Registri dan koneksi nasional memakai SQLite dalam memori.
 */
class RegionalDatabaseManagerTest extends TestCase
{
    private const NATIONAL = 'kopdes_national';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.kopdes_national' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);

        DB::purge(self::NATIONAL);

        $this->artisan('migrate', [
            '--database' => self::NATIONAL,
            '--path' => 'database/migrations/national',
        ])->assertSuccessful();

        DB::connection(self::NATIONAL)->table('provinces')->insert([
            'code' => '12', 'name' => 'Sumatera Utara', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function daftarkanRegional(string $connectionName, array $kredensial, string $status = 'aktif'): void
    {
        $id = DB::connection(self::NATIONAL)->table('regional_databases')->insertGetId([
            'province_code' => '12',
            'name' => 'Regional Sumut',
            'connection_name' => $connectionName,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection(self::NATIONAL)->table('regional_database_credentials')->insert([
            'regional_database_id' => $id,
            'encrypted_credentials' => Crypt::encryptString(json_encode($kredensial)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_koneksi_regional_dipasang_sesuai_kode_provinsi(): void
    {
        $this->daftarkanRegional('kopdes_regional_12', ['driver' => 'sqlite', 'database' => ':memory:']);

        $nama = app(RegionalDatabaseManager::class)->connectionFor('12');

        $this->assertSame('kopdes_regional_12', $nama);
        $this->assertSame('sqlite', DB::connection($nama)->getDriverName());
    }

    public function test_provinsi_tanpa_database_regional_ditolak(): void
    {
        $this->expectException(RuntimeException::class);

        app(RegionalDatabaseManager::class)->connectionFor('12');
    }

    public function test_nama_koneksi_di_luar_pola_ditolak(): void
    {
        $this->daftarkanRegional('kopdes_national', ['driver' => 'sqlite', 'database' => ':memory:']);

        $this->expectException(InvalidArgumentException::class);

        app(RegionalDatabaseManager::class)->connectionFor('12');
    }

    public function test_driver_selain_mysql_dan_sqlite_ditolak(): void
    {
        $this->daftarkanRegional('kopdes_regional_12', ['driver' => 'pgsql', 'database' => 'x']);

        $this->expectException(InvalidArgumentException::class);

        app(RegionalDatabaseManager::class)->connectionFor('12');
    }

    public function test_kredensial_disimpan_dalam_bentuk_terenkripsi(): void
    {
        $this->daftarkanRegional('kopdes_regional_12', ['driver' => 'sqlite', 'database' => '/rahasia/regional.sqlite']);

        $mentah = DB::connection(self::NATIONAL)->table('regional_database_credentials')->value('encrypted_credentials');

        $this->assertStringNotContainsString('/rahasia/regional.sqlite', $mentah);
    }

    public function test_database_regional_nonaktif_tidak_dipakai(): void
    {
        $this->daftarkanRegional('kopdes_regional_12', ['driver' => 'sqlite', 'database' => ':memory:'], 'nonaktif');

        $this->expectException(RuntimeException::class);

        app(RegionalDatabaseManager::class)->connectionFor('12');
    }
}
