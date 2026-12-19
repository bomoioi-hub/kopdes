<?php

namespace Tests\Feature;

use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji master produk, barcode, harga, pemasok, dan gudang di database regional uji (MariaDB lokal).
 */
class ProductCatalogTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $koperasiLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $layanan = app(RegionalCooperativeService::class);
        $this->koperasi = $layanan->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->koperasiLain = $layanan->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');
    }

    private function katalog(): ProductCatalogService
    {
        return app(ProductCatalogService::class);
    }

    public function test_produk_lengkap_dengan_kategori_barcode_dan_harga_tercatat(): void
    {
        $kategori = $this->katalog()->tambahKategori($this->koneksi, $this->koperasi, 'Sembako');
        $produk = $this->katalog()->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras 5 kg', $kategori, 'kg');
        $this->katalog()->tambahBarcode($this->koneksi, $this->koperasi, $produk, '8991234567890');
        $this->katalog()->tetapkanHarga($this->koneksi, $this->koperasi, $produk, 65000, '2026-12-01');

        $db = DB::connection($this->koneksi);

        $this->assertSame('Beras 5 kg', $db->table('products')->where('id', $produk)->value('name'));
        $this->assertSame(1, $db->table('product_units')->where('product_id', $produk)->where('is_base', true)->count());
        $this->assertSame('8991234567890', $db->table('product_barcodes')->where('product_id', $produk)->value('barcode'));
        $this->assertSame('65000.00', $db->table('product_prices')->where('product_id', $produk)->value('price'));
    }

    public function test_kode_produk_ganda_di_koperasi_yang_sama_ditolak(): void
    {
        $this->katalog()->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Gula', null);

        $this->expectException(InvalidArgumentException::class);

        $this->katalog()->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Garam', null);
    }

    public function test_kode_produk_yang_sama_boleh_dipakai_koperasi_lain(): void
    {
        $this->katalog()->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Gula', null);
        $this->katalog()->tambahProduk($this->koneksi, $this->koperasiLain, 'BRG-001', 'Gula', null);

        $this->assertSame(2, DB::connection($this->koneksi)->table('products')->where('code', 'BRG-001')->count());
    }

    public function test_kategori_koperasi_lain_tidak_bisa_dipakai(): void
    {
        $kategoriLain = $this->katalog()->tambahKategori($this->koneksi, $this->koperasiLain, 'Minuman');

        $this->expectException(InvalidArgumentException::class);

        $this->katalog()->tambahProduk($this->koneksi, $this->koperasi, 'BRG-002', 'Teh', $kategoriLain);
    }

    public function test_barcode_ganda_di_koperasi_yang_sama_ditolak(): void
    {
        $produk = $this->katalog()->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Gula', null);
        $this->katalog()->tambahBarcode($this->koneksi, $this->koperasi, $produk, '8990000000001');

        $this->expectException(InvalidArgumentException::class);

        $this->katalog()->tambahBarcode($this->koneksi, $this->koperasi, $produk, '8990000000001');
    }

    public function test_barcode_produk_koperasi_lain_ditolak(): void
    {
        $produkLain = $this->katalog()->tambahProduk($this->koneksi, $this->koperasiLain, 'BRG-009', 'Minyak', null);

        $this->expectException(InvalidArgumentException::class);

        $this->katalog()->tambahBarcode($this->koneksi, $this->koperasi, $produkLain, '8990000000002');
    }

    public function test_harga_negatif_ditolak(): void
    {
        $produk = $this->katalog()->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Gula', null);

        $this->expectException(InvalidArgumentException::class);

        $this->katalog()->tetapkanHarga($this->koneksi, $this->koperasi, $produk, -1, '2026-12-01');
    }

    public function test_pemasok_dengan_nama_ganda_ditolak(): void
    {
        $this->katalog()->tambahPemasok($this->koneksi, $this->koperasi, 'CV Maju Bersama', '0811111111');

        $this->expectException(InvalidArgumentException::class);

        $this->katalog()->tambahPemasok($this->koneksi, $this->koperasi, 'CV Maju Bersama');
    }

    public function test_gudang_unit_harus_milik_koperasi_yang_sama(): void
    {
        $unitLain = app(RegionalCooperativeService::class)
            ->tambahUnit($this->koneksi, $this->koperasiLain, self::UJI_UNIT_LAIN, self::UJI_DESA, 'Unit Lain');

        $this->expectException(InvalidArgumentException::class);

        $this->katalog()->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Salah', $unitLain);
    }

    public function test_gudang_utama_dan_gudang_unit_bisa_dibuat(): void
    {
        $unit = app(RegionalCooperativeService::class)
            ->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $this->katalog()->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Utama');
        $this->katalog()->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $unit);

        $this->assertSame(2, DB::connection($this->koneksi)->table('warehouses')->where('cooperative_id', $this->koperasi)->count());
    }
}
