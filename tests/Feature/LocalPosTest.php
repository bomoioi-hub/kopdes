<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LocalPosService;
use App\Services\LocalSnapshotService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji penjualan offline di database lokal unit, termasuk batas sisa jatah dan penyegaran data.
 */
class LocalPosTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $produk;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        // Database lokal uji berada di memori, sehingga tidak menyentuh file SQLite sungguhan.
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
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');

        DB::connection($this->koneksi)->table('stock_allocations')->insert([
            'cooperative_id' => $this->koperasi,
            'cooperative_unit_id' => $this->unit,
            'product_id' => $this->produk,
            'allocated_quantity' => 10,
            'ceiling_quantity' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function segarkan(): void
    {
        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
    }

    public function test_penyegaran_menyalin_produk_harga_dan_jatah(): void
    {
        $hasil = app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);

        $this->assertSame(['produk' => 1, 'jatah' => 1], $hasil);
        $this->assertSame(10.0, app(LocalPosService::class)->sisaJatah($this->produk));
        $this->assertSame(10000.0, (float) DB::connection('kopdes_local')->table('local_products')->value('unit_price'));
    }

    public function test_penjualan_offline_mengurangi_sisa_jatah(): void
    {
        $this->segarkan();

        app(LocalPosService::class)->jual(1, 'KUNCI-1', [['product_id' => $this->produk, 'quantity' => 3]], 30000);

        $this->assertSame(7.0, app(LocalPosService::class)->sisaJatah($this->produk));
    }

    public function test_penjualan_ditolak_jika_melebihi_sisa_jatah(): void
    {
        $this->segarkan();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tidak mencukupi');

        app(LocalPosService::class)->jual(1, 'KUNCI-2', [['product_id' => $this->produk, 'quantity' => 11]], 110000);
    }

    public function test_penjualan_yang_ditolak_tidak_mengurangi_jatah_atau_mencatat_transaksi(): void
    {
        $this->segarkan();

        try {
            app(LocalPosService::class)->jual(1, 'KUNCI-3', [['product_id' => $this->produk, 'quantity' => 11]], 110000);
        } catch (InvalidArgumentException) {
        }

        $this->assertSame(10.0, app(LocalPosService::class)->sisaJatah($this->produk));
        $this->assertSame(0, DB::connection('kopdes_local')->table('local_sales')->count());
    }

    public function test_jumlah_berulang_untuk_produk_yang_sama_dijumlahkan_sebelum_dicek(): void
    {
        $this->segarkan();

        $this->expectException(InvalidArgumentException::class);

        app(LocalPosService::class)->jual(1, 'KUNCI-4', [
            ['product_id' => $this->produk, 'quantity' => 6],
            ['product_id' => $this->produk, 'quantity' => 6],
        ], 120000);
    }

    public function test_kunci_idempotensi_sama_tidak_mengurangi_jatah_dua_kali(): void
    {
        $this->segarkan();
        $layanan = app(LocalPosService::class);

        $pertama = $layanan->jual(1, 'KUNCI-5', [['product_id' => $this->produk, 'quantity' => 4]], 40000);
        $kedua = $layanan->jual(1, 'KUNCI-5', [['product_id' => $this->produk, 'quantity' => 4]], 40000);

        $this->assertSame($pertama, $kedua);
        $this->assertSame(6.0, $layanan->sisaJatah($this->produk));
    }

    public function test_hpp_diambil_dari_salinan_lokal(): void
    {
        $this->segarkan();

        $id = app(LocalPosService::class)->jual(1, 'KUNCI-6', [['product_id' => $this->produk, 'quantity' => 1]], 10000);

        $baris = DB::connection('kopdes_local')->table('local_sale_items')->where('sale_id', $id)->first();
        $this->assertSame(10000.0, (float) $baris->unit_price);
        $this->assertSame(0.0, (float) $baris->unit_cost);
    }

    public function test_penyegaran_ulang_tidak_mengatur_ulang_penjualan_yang_belum_dikirim(): void
    {
        $this->segarkan();
        app(LocalPosService::class)->jual(1, 'KUNCI-7', [['product_id' => $this->produk, 'quantity' => 4]], 40000);

        $this->segarkan();

        $this->assertSame(6.0, app(LocalPosService::class)->sisaJatah($this->produk));
    }

    public function test_uang_tunai_kurang_ditolak(): void
    {
        $this->segarkan();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('kurang');

        app(LocalPosService::class)->jual(1, 'KUNCI-8', [['product_id' => $this->produk, 'quantity' => 2]], 5000);
    }
}
