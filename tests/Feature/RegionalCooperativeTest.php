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
 * Koneksi regional diperoleh lewat RegionalDatabaseManager, sama seperti di produksi,
 * dan setiap pendaftaran diperiksa terhadap organisasi dan wilayah di database nasional.
 */
class RegionalCooperativeTest extends TestCase
{
    use MenyiapkanDatabaseNasional;

    private const INDUK = '11111111-1111-4111-8111-111111111111';
    private const UNIT = '22222222-2222-4222-8222-222222222222';
    private const INDUK_LAIN = '33333333-3333-4333-8333-333333333333';
    private const UNIT_LAIN = '44444444-4444-4444-8444-444444444444';
    private const INDUK_RIAU = '55555555-5555-4555-8555-555555555555';

    private const DESA_12 = '1201010001';
    private const DESA_12B = '1201010002';

    private string $koneksi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();

        $nasional = DB::connection('kopdes_national');

        foreach (['12' => 'Sumatera Utara', '14' => 'Riau'] as $kode => $nama) {
            $nasional->table('provinces')->insert([
                'code' => $kode, 'name' => $nama, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $nasional->table('regencies')->insert([
            'code' => '1201', 'province_code' => '12', 'name' => 'Tapanuli Selatan', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $nasional->table('districts')->insert([
            'code' => '120101', 'regency_code' => '1201', 'name' => 'Sayur Matua', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([self::DESA_12, self::DESA_12B] as $desa) {
            $nasional->table('villages')->insert([
                'code' => $desa, 'district_code' => '120101', 'name' => "Desa {$desa}", 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->buatOrganisasi(self::INDUK, 'kopdes_induk', '12', null);
        $this->buatOrganisasi(self::UNIT, 'kopdes_unit', '12', self::INDUK);
        $this->buatOrganisasi(self::INDUK_LAIN, 'kopdes_induk', '12', null);
        $this->buatOrganisasi(self::UNIT_LAIN, 'kopdes_unit', '12', self::INDUK_LAIN);
        $this->buatOrganisasi(self::INDUK_RIAU, 'kopdes_induk', '14', null);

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

    private function buatOrganisasi(string $id, string $tipe, string $provinsi, ?string $induk): void
    {
        DB::connection('kopdes_national')->table('organizations')->insert([
            'id' => $id,
            'parent_id' => $induk,
            'type' => $tipe,
            'name' => "Organisasi {$id}",
            'province_code' => $provinsi,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function layanan(): RegionalCooperativeService
    {
        return app(RegionalCooperativeService::class);
    }

    public function test_koperasi_dan_unitnya_tercatat(): void
    {
        $koperasiId = $this->layanan()->tambahKoperasi($this->koneksi, self::INDUK, 'Kopdes Sejahtera', '12');
        $this->layanan()->tambahUnit($this->koneksi, $koperasiId, self::UNIT, self::DESA_12, 'Unit Desa Maju');

        $this->assertSame(1, DB::connection($this->koneksi)->table('cooperatives')->count());
        $this->assertSame(1, DB::connection($this->koneksi)->table('cooperative_units')->where('cooperative_id', $koperasiId)->count());
    }

    public function test_organisasi_yang_tidak_ada_di_nasional_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahKoperasi($this->koneksi, (string) Str::uuid(), 'Kopdes Hantu', '12');
    }

    public function test_organisasi_bertipe_unit_tidak_bisa_jadi_koperasi_induk(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahKoperasi($this->koneksi, self::UNIT, 'Kopdes Salah Tipe', '12');
    }

    public function test_provinsi_koperasi_harus_sama_dengan_organisasi(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahKoperasi($this->koneksi, self::INDUK_RIAU, 'Kopdes Riau', '12');
    }

    public function test_organisasi_yang_sama_tidak_bisa_dua_kali_jadi_koperasi(): void
    {
        $this->layanan()->tambahKoperasi($this->koneksi, self::INDUK, 'Kopdes A', '12');

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahKoperasi($this->koneksi, self::INDUK, 'Kopdes A Lagi', '12');
    }

    public function test_unit_tanpa_koperasi_induk_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahUnit($this->koneksi, (string) Str::uuid(), self::UNIT, self::DESA_12, 'Unit Yatim');
    }

    public function test_unit_harus_berada_di_bawah_koperasi_yang_dipilih(): void
    {
        $koperasiId = $this->layanan()->tambahKoperasi($this->koneksi, self::INDUK, 'Kopdes C', '12');

        $this->expectException(InvalidArgumentException::class);

        // UNIT_LAIN adalah unit milik INDUK_LAIN, bukan INDUK.
        $this->layanan()->tambahUnit($this->koneksi, $koperasiId, self::UNIT_LAIN, self::DESA_12, 'Unit Salah Induk');
    }

    public function test_desa_harus_ada_di_database_nasional(): void
    {
        $koperasiId = $this->layanan()->tambahKoperasi($this->koneksi, self::INDUK, 'Kopdes D', '12');

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahUnit($this->koneksi, $koperasiId, self::UNIT, '9999999999', 'Unit Desa Hantu');
    }

    public function test_organisasi_yang_sama_tidak_bisa_dua_kali_jadi_unit(): void
    {
        $koperasiId = $this->layanan()->tambahKoperasi($this->koneksi, self::INDUK, 'Kopdes B', '12');
        $this->layanan()->tambahUnit($this->koneksi, $koperasiId, self::UNIT, self::DESA_12, 'Unit 1');

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahUnit($this->koneksi, $koperasiId, self::UNIT, self::DESA_12B, 'Unit 2');
    }
}
