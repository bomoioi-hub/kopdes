<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegionalCooperativeService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji ekspor CSV laporan, peta persebaran koperasi, dan pengisian koordinat. Yang diuji juga adalah bahwa
 * akun tanpa izin tetap ditolak walaupun URL-nya diketik langsung, dan bahwa nilai teks yang berbahaya di CSV
 * tidak bisa dijalankan sebagai rumus.
 */
class PetaEksporLaporanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasiBerkoordinat;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $koperasi = app(RegionalCooperativeService::class);
        $this->koperasiBerkoordinat = $koperasi->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $koperasi->tetapkanKoordinat($this->koneksi, $this->koperasiBerkoordinat, 3.5952, 98.6722);
        $koperasi->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, '=HYPERLINK("http://contoh.test")', '12');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function akun(string $nama, string $peran, string $scopeType, ?string $scopeCode = null): User
    {
        $id = $this->akunUji($nama);
        $this->beriPeranUji($id, $peran, $scopeType, $scopeCode);

        return User::on('kopdes_national')->find($id);
    }

    public function test_csv_regional_dapat_diunduh_dengan_ringkasan_per_koperasi(): void
    {
        $regional = $this->akun('Regional Sumut Uji', 'admin_regional', 'regional', '12');

        $respons = $this->actingAs($regional)->get('/laporan/regional/12/csv')->assertOk();

        $this->assertStringContainsString('text/csv', (string) $respons->headers->get('Content-Type'));
        $isi = $respons->streamedContent();
        $this->assertStringContainsString('koperasi,unit,anggota_aktif,penjualan_bersih,simpanan', $isi);
        $this->assertStringContainsString('Kopdes Uji', $isi);
    }

    public function test_nama_koperasi_yang_diawali_rumus_diberi_apostrof_di_csv(): void
    {
        $regional = $this->akun('Regional Sumut Uji', 'admin_regional', 'regional', '12');

        $isi = $this->actingAs($regional)->get('/laporan/regional/12/csv')->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $isi);
        $this->assertStringNotContainsString('"=HYPERLINK', $isi);
    }

    public function test_csv_nasional_dapat_diunduh_oleh_admin_nasional(): void
    {
        $nasional = $this->akun('Nasional Uji', 'admin_nasional', 'national');

        $respons = $this->actingAs($nasional)->get('/laporan/nasional/csv')->assertOk();

        $this->assertStringContainsString('provinsi,status,koperasi,unit,anggota_aktif,penjualan_bersih,simpanan', $respons->streamedContent());
    }

    public function test_peta_hanya_memuat_koperasi_yang_sudah_berkoordinat(): void
    {
        $regional = $this->akun('Regional Sumut Uji', 'admin_regional', 'regional', '12');

        $this->actingAs($regional)->get('/laporan/regional/12/peta')
            ->assertOk()
            ->assertSee('Kopdes Uji')
            ->assertSee('1 koperasi belum memiliki koordinat')
            ->assertDontSee('HYPERLINK');
    }

    public function test_unit_tidak_bisa_membuka_csv_atau_peta(): void
    {
        $unit = $this->akun('Unit Uji', 'admin_unit', 'organization', self::UJI_UNIT);

        $this->actingAs($unit)->get('/laporan/regional/12/csv')->assertForbidden();
        $this->actingAs($unit)->get('/laporan/regional/12/peta')->assertForbidden();
        $this->actingAs($unit)->get('/laporan/nasional/csv')->assertForbidden();
    }

    public function test_koordinat_di_luar_rentang_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('rentang');

        app(RegionalCooperativeService::class)->tetapkanKoordinat($this->koneksi, $this->koperasiBerkoordinat, 95.0, 98.0);
    }
}
