<?php

namespace Tests\Feature;

use App\Services\RegionalCooperativeService;
use App\Services\RegionalCooperativeUserService;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji pengguna yang ditugaskan di koperasi dan unit, di database regional uji (MariaDB lokal).
 */
class RegionalCooperativeUserTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasiId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $this->koperasiId = app(RegionalCooperativeService::class)
            ->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
    }

    private function layanan(): RegionalCooperativeUserService
    {
        return app(RegionalCooperativeUserService::class);
    }

    public function test_pengguna_dengan_peran_induk_ditambahkan_ke_koperasi(): void
    {
        $akun = $this->akunUji('Budi Santoso');
        $this->beriPeranUji($akun, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $this->koperasiId);

        $baris = DB::connection($this->koneksi)->table('cooperative_users')->first();

        $this->assertSame('Budi Santoso', $baris->name);
        $this->assertSame($this->koperasiId, $baris->cooperative_id);
        $this->assertNull($baris->cooperative_unit_id);
    }

    public function test_pengguna_tanpa_peran_di_organisasi_itu_ditolak(): void
    {
        $akun = $this->akunUji('Tanpa Peran');

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $this->koperasiId);
    }

    public function test_akun_nonaktif_di_nasional_ditolak(): void
    {
        $akun = $this->akunUji('Sudah Nonaktif', 'nonaktif');
        $this->beriPeranUji($akun, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $this->koperasiId);
    }

    public function test_admin_unit_ditambahkan_ke_unitnya(): void
    {
        $unitId = app(RegionalCooperativeService::class)
            ->tambahUnit($this->koneksi, $this->koperasiId, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $akun = $this->akunUji('Siti Unit');
        $this->beriPeranUji($akun, 'admin_unit', 'organization', self::UJI_UNIT);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $this->koperasiId, $unitId);

        $this->assertSame(1, DB::connection($this->koneksi)->table('cooperative_users')
            ->where('cooperative_unit_id', $unitId)->count());
    }

    public function test_admin_unit_tidak_bisa_ditambahkan_ke_koperasi_induknya(): void
    {
        $akun = $this->akunUji('Siti Unit');
        $this->beriPeranUji($akun, 'admin_unit', 'organization', self::UJI_UNIT);

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $this->koperasiId);
    }

    public function test_unit_harus_berada_di_bawah_koperasi_yang_dipilih(): void
    {
        $koperasiLain = app(RegionalCooperativeService::class)
            ->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');

        $unitId = app(RegionalCooperativeService::class)
            ->tambahUnit($this->koneksi, $this->koperasiId, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $akun = $this->akunUji('Salah Induk');
        $this->beriPeranUji($akun, 'admin_unit', 'organization', self::UJI_UNIT);

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $koperasiLain, $unitId);
    }

    public function test_pengguna_yang_sama_tidak_bisa_didaftarkan_dua_kali(): void
    {
        $akun = $this->akunUji('Budi Ganda');
        $this->beriPeranUji($akun, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $this->koperasiId);

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->tambahPengguna($this->koneksi, $akun, $this->koperasiId);
    }
}
