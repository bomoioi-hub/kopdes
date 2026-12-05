<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Memastikan skema database nasional terbentuk dengan benar.
 *
 * Tes ini memakai SQLite dalam memori sebagai pengganti MySQL, sehingga bisa dijalankan
 * di mana saja. Skema tetap dibuat dari file migrasi yang sama dengan yang dipakai di MySQL.
 */
class NationalSchemaTest extends TestCase
{
    private const CONNECTION = 'kopdes_national';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.kopdes_national' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);

        DB::purge(self::CONNECTION);

        $this->artisan('migrate', [
            '--database' => self::CONNECTION,
            '--path' => 'database/migrations/national',
            '--realpath' => false,
        ])->assertSuccessful();
    }

    public function test_semua_tabel_nasional_terbentuk(): void
    {
        $tabel = [
            'provinces', 'regencies', 'districts', 'villages',
            'organizations', 'organization_hierarchy',
            'roles', 'permissions', 'role_permissions', 'user_roles',
            'regional_databases', 'regional_database_credentials',
        ];

        foreach ($tabel as $nama) {
            $this->assertTrue(
                Schema::connection(self::CONNECTION)->hasTable($nama),
                "Tabel {$nama} seharusnya ada di database nasional."
            );
        }
    }

    public function test_organisasi_hanya_boleh_bertipe_induk_atau_unit(): void
    {
        DB::connection(self::CONNECTION)->table('provinces')->insert([
            'code' => '12', 'name' => 'Sumatera Utara', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::connection(self::CONNECTION)->table('organizations')->insert([
            'id' => '00000000-0000-0000-0000-000000000001',
            'type' => 'bukan_tipe_yang_valid',
            'name' => 'Uji',
            'province_code' => '12',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
