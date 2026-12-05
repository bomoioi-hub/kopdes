<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PosSaleService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\SaleReturnService;
use App\Services\StockService;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji pembatalan dan retur penjualan di database regional uji.
 */
class ReturPenjualanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

    private User $kasir;

    private User $induk;

    protected function setUp(): void
    {
        parent::setUp();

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

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);
    }

    /**
     * Membuat penjualan 4 kg beras seharga 40.000 (tunai) dan mengembalikan id penjualan serta id baris pertamanya.
     *
     * @return array{0: string, 1: int}
     */
    private function penjualanContoh(string $kunci = 'KUNCI-RETUR'): array
    {
        $id = app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudang, $this->kasir,
            $kunci,
            [['product_id' => $this->produk, 'quantity' => 4]],
            [['method' => 'tunai', 'amount' => 40000]]
        );

        $idBaris = (int) DB::connection($this->koneksi)->table('sale_items')->where('sale_id', $id)->value('id');

        return [$id, $idBaris];
    }

    private function retur(User $siapa, string $saleId, array $barang, string $alasan = 'Barang rusak'): string
    {
        return app(SaleReturnService::class)->retur($siapa, $this->koneksi, $this->koperasi, $saleId, $barang, $alasan);
    }

    private function saldo(): float
    {
        return app(StockService::class)->saldo($this->koneksi, $this->gudang, $this->produk);
    }

    private function statusPenjualan(string $saleId): string
    {
        return (string) DB::connection($this->koneksi)->table('sales')->where('id', $saleId)->value('status');
    }

    public function test_retur_sebagian_mengembalikan_stok_dan_status_menjadi_retur_sebagian(): void
    {
        [$saleId, $idBaris] = $this->penjualanContoh();

        $this->assertSame(6.0, $this->saldo());

        $this->retur($this->kasir, $saleId, [$idBaris => 1]);

        $this->assertSame(7.0, $this->saldo());
        $this->assertSame('retur_sebagian', $this->statusPenjualan($saleId));
        $this->assertSame('10000.00', DB::connection($this->koneksi)->table('sale_returns')->where('sale_id', $saleId)->value('total_refund'));
    }

    public function test_retur_melebihi_jumlah_terjual_ditolak_dan_stok_tidak_berubah(): void
    {
        [$saleId, $idBaris] = $this->penjualanContoh();

        $this->retur($this->kasir, $saleId, [$idBaris => 1]);

        try {
            $this->retur($this->kasir, $saleId, [$idBaris => 4]);
            $this->fail('Seharusnya ditolak karena melebihi sisa yang bisa diretur.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(7.0, $this->saldo());
            $this->assertSame(1, DB::connection($this->koneksi)->table('sale_returns')->where('sale_id', $saleId)->count());
        }
    }

    public function test_retur_kumulatif_melebihi_jumlah_terjual_ditolak_dan_penjualan_menjadi_dibatalkan_saat_habis(): void
    {
        [$saleId, $idBaris] = $this->penjualanContoh();

        $this->retur($this->kasir, $saleId, [$idBaris => 3]);
        $this->assertSame('retur_sebagian', $this->statusPenjualan($saleId));

        try {
            $this->retur($this->kasir, $saleId, [$idBaris => 2]);
            $this->fail('Seharusnya ditolak karena total retur melebihi jumlah terjual.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(9.0, $this->saldo());
        }

        $this->retur($this->kasir, $saleId, [$idBaris => 1]);

        $this->assertSame(10.0, $this->saldo());
        $this->assertSame('dibatalkan', $this->statusPenjualan($saleId));
    }

    public function test_penjualan_yang_sudah_habis_tidak_bisa_diretur_lagi(): void
    {
        [$saleId, $idBaris] = $this->penjualanContoh();

        $this->retur($this->kasir, $saleId, [$idBaris => 4]);

        $this->expectException(InvalidArgumentException::class);

        $this->retur($this->kasir, $saleId, [$idBaris => 1]);
    }

    public function test_pembatalan_penuh_oleh_induk_mengembalikan_seluruh_stok(): void
    {
        [$saleId] = $this->penjualanContoh();

        app(SaleReturnService::class)->batalkan($this->induk, $this->koneksi, $this->koperasi, $saleId, 'Salah input pelanggan');

        $this->assertSame(10.0, $this->saldo());
        $this->assertSame('dibatalkan', $this->statusPenjualan($saleId));
        $this->assertSame('40000.00', DB::connection($this->koneksi)->table('sale_returns')->where('sale_id', $saleId)->value('total_refund'));
        $this->assertSame('pembatalan', DB::connection($this->koneksi)->table('sale_returns')->where('sale_id', $saleId)->value('type'));
    }

    public function test_pembatalan_oleh_kasir_ditolak(): void
    {
        [$saleId] = $this->penjualanContoh();

        $this->expectException(AuthorizationException::class);

        app(SaleReturnService::class)->batalkan($this->kasir, $this->koneksi, $this->koperasi, $saleId, 'Ingin batal');
    }

    public function test_alasan_kosong_ditolak_dan_stok_tidak_berubah(): void
    {
        [$saleId, $idBaris] = $this->penjualanContoh();

        try {
            $this->retur($this->kasir, $saleId, [$idBaris => 1], '   ');
            $this->fail('Seharusnya ditolak karena alasan kosong.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(6.0, $this->saldo());
            $this->assertSame(0, DB::connection($this->koneksi)->table('sale_returns')->count());
        }
    }

    public function test_induk_dari_koperasi_lain_tidak_bisa_membatalkan(): void
    {
        [$saleId] = $this->penjualanContoh();

        $idLain = $this->akunUji('Induk Lain Uji');
        $this->beriPeranUji($idLain, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $indukLain = User::on('kopdes_national')->find($idLain);

        $this->expectException(AuthorizationException::class);

        app(SaleReturnService::class)->batalkan($indukLain, $this->koneksi, $this->koperasi, $saleId, 'Coba batalkan');
    }

    public function test_penjualan_yang_sudah_dibatalkan_tidak_bisa_dibatalkan_lagi(): void
    {
        [$saleId] = $this->penjualanContoh();

        app(SaleReturnService::class)->batalkan($this->induk, $this->koneksi, $this->koperasi, $saleId, 'Pertama');

        $this->expectException(InvalidArgumentException::class);

        app(SaleReturnService::class)->batalkan($this->induk, $this->koneksi, $this->koperasi, $saleId, 'Kedua');
    }

    public function test_pembatalan_setelah_retur_sebagian_hanya_mengembalikan_sisa(): void
    {
        [$saleId, $idBaris] = $this->penjualanContoh();

        $this->retur($this->kasir, $saleId, [$idBaris => 1]);

        app(SaleReturnService::class)->batalkan($this->induk, $this->koneksi, $this->koperasi, $saleId, 'Batalkan sisanya');

        $this->assertSame(10.0, $this->saldo());
        $this->assertSame('dibatalkan', $this->statusPenjualan($saleId));
        $this->assertSame('30000.00', DB::connection($this->koneksi)->table('sale_returns')->where('sale_id', $saleId)->where('type', 'pembatalan')->value('total_refund'));
    }
}
