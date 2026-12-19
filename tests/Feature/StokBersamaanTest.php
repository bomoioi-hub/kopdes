<?php

namespace Tests\Feature;

use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Skenario wajib: stok tidak boleh menjadi negatif akibat transaksi bersamaan. Karena tes berjalan dalam satu
 * proses, yang diuji adalah dua hal yang menjamin itu: pencatatan mengunci baris gudang sebelum memeriksa saldo,
 * dan pengeluaran yang melebihi saldo ditolak tanpa meninggalkan saldo negatif.
 */
class StokBersamaanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $gudang;

    private string $produk;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-06 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $regional = app(RegionalCooperativeService::class);
        $this->koperasi = $regional->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $unit = $regional->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $this->gudang = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Uji', $unit);

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 3, 'masuk', 'Stok awal');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pencatatan_keluar_mengunci_baris_gudang_sebelum_memeriksa_saldo(): void
    {
        $sql = [];
        DB::connection($this->koneksi)->listen(function ($kueri) use (&$sql) {
            $sql[] = strtolower($kueri->sql);
        });

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -1, 'keluar', 'Penjualan uji');

        $posisiKunci = collect($sql)->search(fn ($s) => str_contains($s, 'warehouses') && str_contains($s, 'for update'));
        $posisiInsert = collect($sql)->search(fn ($s) => str_contains($s, 'insert into') && str_contains($s, 'stock_movements'));

        $this->assertNotFalse($posisiKunci, 'Baris gudang harus dikunci dengan FOR UPDATE.');
        $this->assertNotFalse($posisiInsert);
        $this->assertLessThan($posisiInsert, $posisiKunci, 'Kunci harus dipasang sebelum pergerakan dicatat.');
    }

    public function test_pengeluaran_melebihi_saldo_ditolak_dan_saldo_tidak_negatif(): void
    {
        $stok = app(StockService::class);
        $stok->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -2, 'keluar', 'Penjualan pertama');

        try {
            $stok->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -2, 'keluar', 'Penjualan kedua');
            $this->fail('Pengeluaran yang melebihi saldo seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Stok', $e->getMessage());
        }

        $this->assertSame(1.0, $stok->saldo($this->koneksi, $this->gudang, $this->produk));
        $this->assertSame(0, DB::connection($this->koneksi)->table('stock_movements')->where('reference', 'Penjualan kedua')->count(), 'Pengeluaran yang ditolak tidak boleh tercatat.');
    }
}
