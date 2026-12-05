<?php

namespace Tests\Feature;

use App\Services\RegionalCooperativeService;
use App\Services\RegionalDatabaseManager;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji identitas koperasi di database regional uji (MariaDB lokal).
 * Koneksi regional diperoleh lewat RegionalDatabaseManager, sama seperti di produksi.
 */
class RegionalCooperativeTest extends TestCase
{
    use MenyiapkanDatabaseNasional;

    private string $koneksi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();

        $nasional = DB::connection('kopdes_national');
        $nasional->table('provinces')->insert([
            'code' => '12', 'name' => 'Sumatera Utara', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $idRegional = $nasional->table('regional_databases')->insertGetId([
            'province_code' => '12',
            'name' => 'Regional Sumut',
            'connection_name' => 'kopdes_regional_12',
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $nasional->table('regional_database_credentials')->insert([
            'regional_database_id' => $idRegional,
            'encrypted_credentials' => Crypt::encryptString(json_encode($this->kredensialRegionalUji())),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->koneksi = app(RegionalDatabaseManager::class)->connectionFor('12');
        $this->siapkanDatabaseRegional($this->koneksi);
    }

    public function test_koperasi_dan_unitnya_tercatat(): void
    {
        $layanan = app(RegionalCooperativeService::class);

        $koperasiId = $layanan->tambahKoperasi($this->koneksi, (string) Str::uuid(), 'Kopdes Sejahtera', '12');
        $layanan->tambahUnit($this->koneksi, $koperasiId, (string) Str::uuid(), '1201010001', 'Unit Desa Maju');

        $this->assertSame(1, DB::connection($this->koneksi)->table('cooperatives')->count());
        $this->assertSame(1, DB::connection($this->koneksi)->table('cooperative_units')->where('cooperative_id', $koperasiId)->count());
    }

    public function test_organisasi_yang_sama_tidak_bisa_dua_kali_jadi_koperasi(): void
    {
        $layanan = app(RegionalCooperativeService::class);
        $organisasi = (string) Str::uuid();

        $layanan->tambahKoperasi($this->koneksi, $organisasi, 'Kopdes A', '12');

        $this->expectException(InvalidArgumentException::class);

        $layanan->tambahKoperasi($this->koneksi, $organisasi, 'Kopdes A Lagi', '12');
    }

    public function test_unit_tanpa_koperasi_induk_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(RegionalCooperativeService::class)->tambahUnit(
            $this->koneksi, (string) Str::uuid(), (string) Str::uuid(), '1201010001', 'Unit Yatim'
        );
    }

    public function test_organisasi_yang_sama_tidak_bisa_dua_kali_jadi_unit(): void
    {
        $layanan = app(RegionalCooperativeService::class);
        $koperasiId = $layanan->tambahKoperasi($this->koneksi, (string) Str::uuid(), 'Kopdes B', '12');
        $unit = (string) Str::uuid();

        $layanan->tambahUnit($this->koneksi, $koperasiId, $unit, '1201010001', 'Unit 1');

        $this->expectException(InvalidArgumentException::class);

        $layanan->tambahUnit($this->koneksi, $koperasiId, $unit, '1201010002', 'Unit 2');
    }
}
