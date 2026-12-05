<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PosSaleService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockService;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji transaksi penjualan kasir di database regional uji.
 */
class PenjualanPosTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

    private string $produkTanpaHarga;

    private User $kasir;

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
        $this->produkTanpaHarga = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-002', 'Minyak', null, 'liter');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 10, 'masuk', 'Stok awal');

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);
    }

    private function jualan(array $barang, array $pembayaran, string $kunci = 'KUNCI-1', float $diskon = 0.0, float $pajak = 0.0, ?User $siapa = null): string
    {
        return app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudang, $siapa ?? $this->kasir,
            $kunci, $barang, $pembayaran, $diskon, $pajak
        );
    }

    private function saldo(): float
    {
        return app(StockService::class)->saldo($this->koneksi, $this->gudang, $this->produk);
    }

    private function hitung(string $tabel): int
    {
        return DB::connection($this->koneksi)->table($tabel)->count();
    }

    public function test_penjualan_tunai_tercatat_dan_stok_berkurang(): void
    {
        $id = $this->jualan(
            [['product_id' => $this->produk, 'quantity' => 2]],
            [['method' => 'tunai', 'amount' => 20000]]
        );

        $this->assertSame('20000.00', DB::connection($this->koneksi)->table('sales')->where('id', $id)->value('total'));
        $this->assertSame(8.0, $this->saldo());
    }

    public function test_pajak_dihitung_dari_dasar_setelah_diskon(): void
    {
        $id = $this->jualan(
            [['product_id' => $this->produk, 'quantity' => 2]],
            [['method' => 'tunai', 'amount' => 22000]],
            'KUNCI-PAJAK', 0.0, 10.0
        );

        $this->assertSame('22000.00', DB::connection($this->koneksi)->table('sales')->where('id', $id)->value('total'));
    }

    public function test_pembayaran_kurang_dari_total_ditolak_dan_stok_tidak_berubah(): void
    {
        try {
            $this->jualan(
                [['product_id' => $this->produk, 'quantity' => 2]],
                [['method' => 'tunai', 'amount' => 19000]]
            );
            $this->fail('Seharusnya ditolak karena pembayaran kurang.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(0, $this->hitung('sales'));
            $this->assertSame(10.0, $this->saldo());
        }
    }

    public function test_pembayaran_kombinasi_tunai_dan_qris_diterima(): void
    {
        $id = $this->jualan(
            [['product_id' => $this->produk, 'quantity' => 2]],
            [
                ['method' => 'tunai', 'amount' => 5000],
                ['method' => 'qris', 'amount' => 15000, 'provider' => 'Penyedia Uji'],
            ]
        );

        $this->assertSame(2, DB::connection($this->koneksi)->table('payments')->where('sale_id', $id)->count());
    }

    public function test_qris_tanpa_penyedia_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->jualan(
            [['product_id' => $this->produk, 'quantity' => 2]],
            [['method' => 'qris', 'amount' => 20000]]
        );
    }

    public function test_stok_tidak_cukup_membatalkan_seluruh_transaksi(): void
    {
        try {
            $this->jualan(
                [['product_id' => $this->produk, 'quantity' => 11]],
                [['method' => 'tunai', 'amount' => 110000]]
            );
            $this->fail('Seharusnya ditolak karena stok tidak cukup.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(0, $this->hitung('sales'));
            $this->assertSame(0, $this->hitung('sale_items'));
            $this->assertSame(0, $this->hitung('payments'));
            $this->assertSame(10.0, $this->saldo());
        }
    }

    public function test_kunci_idempotensi_tidak_membuat_penjualan_ganda(): void
    {
        $barang = [['product_id' => $this->produk, 'quantity' => 2]];
        $bayar = [['method' => 'tunai', 'amount' => 20000]];

        $pertama = $this->jualan($barang, $bayar, 'KIRIM-ULANG');
        $kedua = $this->jualan($barang, $bayar, 'KIRIM-ULANG');

        $this->assertSame($pertama, $kedua);
        $this->assertSame(1, $this->hitung('sales'));
        $this->assertSame(8.0, $this->saldo());
    }

    public function test_kasir_tanpa_izin_penjualan_ditolak(): void
    {
        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $induk = User::on('kopdes_national')->find($idInduk);

        $this->expectException(AuthorizationException::class);

        $this->jualan(
            [['product_id' => $this->produk, 'quantity' => 1]],
            [['method' => 'tunai', 'amount' => 10000]],
            'KUNCI-IZIN',
            0.0,
            0.0,
            $induk
        );
    }

    public function test_produk_tanpa_harga_yang_berlaku_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->jualan(
            [['product_id' => $this->produkTanpaHarga, 'quantity' => 1]],
            [['method' => 'tunai', 'amount' => 10000]]
        );
    }

    public function test_diskon_melebihi_subtotal_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->jualan(
            [['product_id' => $this->produk, 'quantity' => 1]],
            [['method' => 'tunai', 'amount' => 1000]],
            'KUNCI-DISKON',
            20000.0
        );
    }
}
