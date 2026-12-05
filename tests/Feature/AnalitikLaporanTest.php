<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AnalitikService;
use App\Services\AnggotaService;
use App\Services\PosSaleService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\SimpananService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji laporan agregat nasional dan regional, termasuk provinsi yang tidak bisa dihubungi.
 */
class AnalitikLaporanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

    private User $kasir;

    private User $adminNasional;

    private User $adminRegionalSumut;

    private User $adminRegionalRiau;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $koperasi = app(RegionalCooperativeService::class);
        $this->koperasi = $koperasi->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = $koperasi->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->gudang = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 10, 'masuk', 'Stok awal');

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);

        $idNasional = $this->akunUji('Nasional Uji');
        $this->beriPeranUji($idNasional, 'admin_nasional', 'national', null);
        $this->adminNasional = User::on('kopdes_national')->find($idNasional);

        $idSumut = $this->akunUji('Regional Sumut Uji');
        $this->beriPeranUji($idSumut, 'admin_regional', 'regional', '12');
        $this->adminRegionalSumut = User::on('kopdes_national')->find($idSumut);

        $idRiau = $this->akunUji('Regional Riau Uji');
        $this->beriPeranUji($idRiau, 'admin_regional', 'regional', '14');
        $this->adminRegionalRiau = User::on('kopdes_national')->find($idRiau);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function datakanTransaksi(): void
    {
        app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudang, $this->kasir,
            'KUNCI-ANALITIK',
            [['product_id' => $this->produk, 'quantity' => 2]],
            [['method' => 'tunai', 'amount' => 20000]]
        );

        $anggota = app(AnggotaService::class)->daftarkan($this->kasir, $this->koneksi, $this->koperasi, $this->unit, 'Anggota Uji');
        app(SimpananService::class)->catat($this->kasir, $this->koneksi, $this->koperasi, $anggota, 'simpanan_sukarela', 'setoran', 50000);
    }

    /**
     * Mendaftarkan provinsi 14 sebagai database regional yang aktif tetapi tanpa kredensial, sehingga tidak bisa dihubungi.
     */
    private function daftarkanProvinsiTidakTerhubung(): void
    {
        DB::connection('kopdes_national')->table('provinces')->insert([
            'code' => '14', 'name' => 'Riau', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('kopdes_national')->table('regional_databases')->insert([
            'province_code' => '14', 'name' => 'Regional Riau', 'connection_name' => 'kopdes_regional_14',
            'status' => 'aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_laporan_nasional_menjumlahkan_angka_agregat(): void
    {
        $this->datakanTransaksi();

        $laporan = app(AnalitikService::class)->nasional($this->adminNasional);

        $this->assertSame(1, $laporan['total']['koperasi']);
        $this->assertSame(1, $laporan['total']['unit']);
        $this->assertSame(1, $laporan['total']['anggota_aktif']);
        $this->assertSame(20000.0, $laporan['total']['penjualan_bersih']);
        $this->assertSame(50000.0, $laporan['total']['simpanan']);
    }

    public function test_provinsi_tidak_terhubung_ditandai_dan_tidak_menggagalkan_laporan(): void
    {
        $this->datakanTransaksi();
        $this->daftarkanProvinsiTidakTerhubung();

        $laporan = app(AnalitikService::class)->nasional($this->adminNasional);

        $statusRiau = collect($laporan['per_provinsi'])->firstWhere('provinsi', '14')['status'];

        $this->assertSame('tidak_dapat_dihubungi', $statusRiau);
        $this->assertSame(20000.0, $laporan['total']['penjualan_bersih']);
    }

    public function test_laporan_regional_menampilkan_rincian_per_koperasi(): void
    {
        $this->datakanTransaksi();

        $laporan = app(AnalitikService::class)->regional($this->adminRegionalSumut, '12');

        $this->assertCount(1, $laporan['koperasi']);
        $this->assertSame('Kopdes Uji', $laporan['koperasi'][0]['nama']);
        $this->assertSame(1, $laporan['koperasi'][0]['unit']);
        $this->assertSame(20000.0, $laporan['koperasi'][0]['penjualan_bersih']);
        $this->assertSame(50000.0, $laporan['koperasi'][0]['simpanan']);
    }

    public function test_admin_regional_tidak_bisa_melihat_provinsi_lain(): void
    {
        $this->expectException(AuthorizationException::class);

        app(AnalitikService::class)->regional($this->adminRegionalRiau, '12');
    }

    public function test_kasir_tidak_bisa_melihat_laporan_nasional(): void
    {
        $this->expectException(AuthorizationException::class);

        app(AnalitikService::class)->nasional($this->kasir);
    }

    public function test_admin_regional_tidak_bisa_melihat_laporan_nasional(): void
    {
        $this->expectException(AuthorizationException::class);

        app(AnalitikService::class)->nasional($this->adminRegionalSumut);
    }
}
