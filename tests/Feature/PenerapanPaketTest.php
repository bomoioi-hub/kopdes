<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
use App\Services\LocalPosService;
use App\Services\LocalSnapshotService;
use App\Services\PenerapanPaketService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockService;
use App\Services\TransferPaketService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji penerapan paket transfer yang sudah diimpor menjadi penjualan resmi di database regional:
 * keberhasilan, penerapan ulang yang aman, dan penjualan yang tertahan karena harga atau stok.
 */
class PenerapanPaketTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

    private User $kasir;

    /** @var array{sign_public: string, sign_secret: string, box_public: string, box_secret: string} */
    private array $kunciKasir;

    /** @var array{sign_public: string, sign_secret: string, box_public: string, box_secret: string} */
    private array $kunciInduk;

    private string $paketId;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        config(['database.connections.kopdes_local.database' => ':memory:']);
        DB::purge('kopdes_local');
        Artisan::call('migrate', ['--database' => 'kopdes_local', '--path' => 'database/migrations/local']);

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $this->koperasi = app(RegionalCooperativeService::class)
            ->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = app(RegionalCooperativeService::class)
            ->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->gudang = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 10, 'masuk', 'Stok awal');

        DB::connection($this->koneksi)->table('stock_allocations')->insert([
            'cooperative_id' => $this->koperasi,
            'cooperative_unit_id' => $this->unit,
            'product_id' => $this->produk,
            'allocated_quantity' => 10,
            'ceiling_quantity' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);

        $kripto = app(KriptografiPaketService::class);
        $this->kunciKasir = $kripto->buatKunci();
        $this->kunciInduk = $kripto->buatKunci();
        app(KunciManajerService::class)->daftarkan($idKasir, $this->kunciKasir['sign_public'], $this->kunciKasir['box_public']);

        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
        app(LocalPosService::class)->jual($this->kasir->id, 'TERAPKAN-1', [['product_id' => $this->produk, 'quantity' => 2]], 20000);
        app(LocalPosService::class)->jual($this->kasir->id, 'TERAPKAN-2', [['product_id' => $this->produk, 'quantity' => 3]], 30000);

        $paket = app(TransferPaketService::class)->ekspor(
            $this->koperasi, $this->unit, $this->kasir->id, $this->kunciKasir['sign_secret'], $this->kunciInduk['box_public']
        );
        $this->paketId = app(TransferPaketService::class)->impor(
            $this->koneksi, $this->koperasi, $this->unit, $paket, $this->kunciInduk
        )['id'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function terapkan(): array
    {
        return app(PenerapanPaketService::class)->terapkan($this->koneksi, $this->koperasi, $this->unit, $this->gudang, $this->paketId);
    }

    public function test_penerapan_membuat_penjualan_resmi_dan_menandai_paket_diterapkan(): void
    {
        $hasil = $this->terapkan();

        $this->assertSame(['diterapkan' => 2, 'tertahan' => 0], $hasil);
        $this->assertSame(2, DB::connection($this->koneksi)->table('sales')->count());
        $this->assertSame('diterapkan', DB::connection($this->koneksi)->table('import_packages')->value('status'));
    }

    public function test_penerapan_ulang_tidak_menggandakan_penjualan(): void
    {
        $this->terapkan();

        DB::connection($this->koneksi)->table('import_packages')->update(['status' => 'tertahan']);
        DB::connection($this->koneksi)->table('import_package_sales')->update(['status' => 'tertahan']);
        $this->terapkan();

        $this->assertSame(2, DB::connection($this->koneksi)->table('sales')->count());
    }

    public function test_penjualan_tertahan_jika_harga_pusat_berubah(): void
    {
        app(ProductCatalogService::class)->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 12000, '2026-12-01');

        $hasil = $this->terapkan();

        $this->assertSame(['diterapkan' => 0, 'tertahan' => 2], $hasil);
        $this->assertSame(0, DB::connection($this->koneksi)->table('sales')->count());
        $this->assertSame('tertahan', DB::connection($this->koneksi)->table('import_packages')->value('status'));
        $this->assertStringContainsString('berubah', DB::connection($this->koneksi)->table('import_package_sales')->value('sync_error'));
    }

    public function test_penjualan_tertahan_jika_stok_pusat_tidak_cukup(): void
    {
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -8, 'keluar', 'Pengeluaran lain');

        $hasil = $this->terapkan();

        $this->assertSame(['diterapkan' => 1, 'tertahan' => 1], $hasil);
        $this->assertSame(1, DB::connection($this->koneksi)->table('sales')->count());
        $this->assertSame('tertahan', DB::connection($this->koneksi)->table('import_packages')->value('status'));
    }
}
