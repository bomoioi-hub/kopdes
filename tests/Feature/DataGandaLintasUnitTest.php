<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PosSaleService;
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
 * Menguji pengecekan data ganda lintas unit: kunci idempotensi yang sama tidak boleh dianggap penjualan yang
 * sudah tercatat jika milik unit lain dalam koperasi yang sama.
 */
class DataGandaLintasUnitTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private const UNIT_DUA = '55555555-5555-4555-8555-555555555555';

    private string $koneksi;

    private string $koperasi;

    private string $unitSatu;

    private string $unitDua;

    private string $gudangSatu;

    private string $gudangDua;

    private string $produk;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $regional = app(RegionalCooperativeService::class);
        $this->koperasi = $regional->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unitSatu = $regional->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Satu');

        $this->organisasiUji(self::UNIT_DUA, 'kopdes_unit', self::UJI_INDUK);
        $this->unitDua = $regional->tambahUnit($this->koneksi, $this->koperasi, self::UNIT_DUA, self::UJI_DESA, 'Unit Dua');

        $katalog = app(ProductCatalogService::class);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');
        $this->gudangSatu = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Satu', $this->unitSatu);
        $this->gudangDua = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Dua', $this->unitDua);

        foreach ([$this->unitSatu, $this->unitDua] as $unit) {
            DB::connection($this->koneksi)->table('stock_allocations')->insert([
                'cooperative_id' => $this->koperasi,
                'cooperative_unit_id' => $unit,
                'product_id' => $this->produk,
                'allocated_quantity' => 10,
                'ceiling_quantity' => 20,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudangSatu, $this->produk, 10, 'masuk', 'Stok awal');
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudangDua, $this->produk, 10, 'masuk', 'Stok awal');

        $idKasir = $this->akunUji('Kasir Dua Unit');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UNIT_DUA);
        $this->kasir = User::on('kopdes_national')->find($idKasir);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_kunci_milik_unit_lain_ditolak_dan_penjualan_pertama_tidak_berubah(): void
    {
        $barang = [['product_id' => $this->produk, 'quantity' => 2]];
        $pembayaran = [['method' => 'tunai', 'amount' => 20000]];

        app(PosSaleService::class)->buatTransaksi($this->koneksi, $this->koperasi, $this->unitSatu, $this->gudangSatu, $this->kasir, 'SAMA-1', $barang, $pembayaran);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('dipakai oleh unit lain');

        try {
            app(PosSaleService::class)->buatTransaksi($this->koneksi, $this->koperasi, $this->unitDua, $this->gudangDua, $this->kasir, 'SAMA-1', $barang, $pembayaran);
        } finally {
            $this->assertSame(1, DB::connection($this->koneksi)->table('sales')->where('idempotency_key', 'SAMA-1')->count());
            $this->assertSame($this->unitSatu, DB::connection($this->koneksi)->table('sales')->value('cooperative_unit_id'));
        }
    }

    public function test_pengiriman_ulang_dari_unit_yang_sama_tetap_tidak_menggandakan(): void
    {
        $barang = [['product_id' => $this->produk, 'quantity' => 2]];
        $pembayaran = [['method' => 'tunai', 'amount' => 20000]];

        $pertama = app(PosSaleService::class)->buatTransaksi($this->koneksi, $this->koperasi, $this->unitSatu, $this->gudangSatu, $this->kasir, 'SAMA-2', $barang, $pembayaran);
        $kedua = app(PosSaleService::class)->buatTransaksi($this->koneksi, $this->koperasi, $this->unitSatu, $this->gudangSatu, $this->kasir, 'SAMA-2', $barang, $pembayaran);

        $this->assertSame($pertama, $kedua);
        $this->assertSame(1, DB::connection($this->koneksi)->table('sales')->where('idempotency_key', 'SAMA-2')->count());
    }
}
