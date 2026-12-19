<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DistribusiService;
use App\Services\PengadaanService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji pesanan pembelian, penerimaan barang, dan surat jalan dari gudang induk ke gudang unit.
 */
class PengadaanDistribusiTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudangInduk;

    private string $gudangUnit;

    private string $produk;

    private string $pemasok;

    private User $induk;

    private User $kasir;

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
        $this->gudangInduk = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Induk');
        $this->gudangUnit = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $this->pemasok = $katalog->tambahPemasok($this->koneksi, $this->koperasi, 'Pemasok Uji');

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pesan(float $jumlah = 10): string
    {
        return app(PengadaanService::class)->buatPesanan($this->induk, $this->koneksi, $this->koperasi, $this->pemasok, [
            ['product_id' => $this->produk, 'quantity' => $jumlah, 'unit_cost' => 8000],
        ]);
    }

    private function itemPesanan(string $pesananId): int
    {
        return (int) DB::connection($this->koneksi)->table('purchase_order_items')->where('purchase_order_id', $pesananId)->value('id');
    }

    private function terimaSebagian(string $pesananId, float $jumlah, string $kode = 'B-1', ?string $kedaluwarsa = '2026-12-20'): void
    {
        app(PengadaanService::class)->terimaBarang($this->induk, $this->koneksi, $this->koperasi, $pesananId, $this->gudangInduk, [
            ['item_id' => $this->itemPesanan($pesananId), 'quantity' => $jumlah, 'kode_batch' => $kode, 'kedaluwarsa' => $kedaluwarsa],
        ]);
    }

    private function saldo(string $gudang): float
    {
        return app(StockService::class)->saldo($this->koneksi, $gudang, $this->produk);
    }

    private function statusPesanan(string $pesananId): string
    {
        return (string) DB::connection($this->koneksi)->table('purchase_orders')->where('id', $pesananId)->value('status');
    }

    public function test_penerimaan_sebagian_menambah_stok_induk_dan_status_menjadi_sebagian(): void
    {
        $pesanan = $this->pesan(10);

        $this->terimaSebagian($pesanan, 4);

        $this->assertSame(4.0, $this->saldo($this->gudangInduk));
        $this->assertSame('sebagian', $this->statusPesanan($pesanan));
    }

    public function test_penerimaan_melebihi_sisa_pesanan_ditolak(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 6);

        try {
            $this->terimaSebagian($pesanan, 5);
            $this->fail('Seharusnya ditolak karena melebihi sisa pesanan.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(6.0, $this->saldo($this->gudangInduk));
        }
    }

    public function test_penerimaan_lengkap_mengubah_status_menjadi_diterima(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 4);
        $this->terimaSebagian($pesanan, 6, 'B-2');

        $this->assertSame('diterima', $this->statusPesanan($pesanan));
        $this->assertSame(10.0, $this->saldo($this->gudangInduk));
    }

    public function test_pesanan_yang_sudah_ada_barang_masuk_tidak_bisa_dibatalkan(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 2);

        $this->expectException(InvalidArgumentException::class);

        app(PengadaanService::class)->batalkanPesanan($this->induk, $this->koneksi, $this->koperasi, $pesanan);
    }

    public function test_kasir_unit_tidak_bisa_membuat_pesanan(): void
    {
        $this->expectException(AuthorizationException::class);

        app(PengadaanService::class)->buatPesanan($this->kasir, $this->koneksi, $this->koperasi, $this->pemasok, [
            ['product_id' => $this->produk, 'quantity' => 1, 'unit_cost' => 8000],
        ]);
    }

    public function test_surat_jalan_mengurangi_induk_dan_menambah_unit_setelah_diterima(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 10, 'B-JALAN', '2026-12-20');

        $suratJalan = app(DistribusiService::class)->buatDanKirim($this->induk, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangUnit, [
            ['product_id' => $this->produk, 'quantity' => 3],
        ]);

        $this->assertSame(7.0, $this->saldo($this->gudangInduk));
        $this->assertSame(0.0, $this->saldo($this->gudangUnit));

        app(DistribusiService::class)->terimaSuratJalan($this->kasir, $this->koneksi, $this->koperasi, $suratJalan);

        $this->assertSame(3.0, $this->saldo($this->gudangUnit));
        $this->assertSame('diterima', DB::connection($this->koneksi)->table('delivery_notes')->where('id', $suratJalan)->value('status'));

        $batchUnit = DB::connection($this->koneksi)->table('stock_batches')
            ->where('warehouse_id', $this->gudangUnit)->first();
        $this->assertSame('B-JALAN', $batchUnit->batch_code);
        $this->assertSame('2026-12-20', $batchUnit->expiry_date);
    }

    public function test_surat_jalan_melebihi_stok_induk_ditolak_tanpa_mengubah_apa_pun(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 2);

        try {
            app(DistribusiService::class)->buatDanKirim($this->induk, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangUnit, [
                ['product_id' => $this->produk, 'quantity' => 5],
            ]);
            $this->fail('Seharusnya ditolak karena stok induk tidak cukup.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(2.0, $this->saldo($this->gudangInduk));
            $this->assertSame(0, DB::connection($this->koneksi)->table('delivery_notes')->count());
        }
    }

    public function test_surat_jalan_tidak_bisa_diterima_dua_kali(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 5);
        $suratJalan = app(DistribusiService::class)->buatDanKirim($this->induk, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangUnit, [
            ['product_id' => $this->produk, 'quantity' => 2],
        ]);
        app(DistribusiService::class)->terimaSuratJalan($this->kasir, $this->koneksi, $this->koperasi, $suratJalan);

        $this->expectException(InvalidArgumentException::class);

        app(DistribusiService::class)->terimaSuratJalan($this->kasir, $this->koneksi, $this->koperasi, $suratJalan);
    }

    public function test_kasir_tidak_bisa_mengirim_surat_jalan(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 5);

        $this->expectException(AuthorizationException::class);

        app(DistribusiService::class)->buatDanKirim($this->kasir, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangUnit, [
            ['product_id' => $this->produk, 'quantity' => 1],
        ]);
    }

    public function test_surat_jalan_ke_gudang_induk_sendiri_ditolak(): void
    {
        $pesanan = $this->pesan(10);
        $this->terimaSebagian($pesanan, 5);

        $this->expectException(InvalidArgumentException::class);

        app(DistribusiService::class)->buatDanKirim($this->induk, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangInduk, [
            ['product_id' => $this->produk, 'quantity' => 1],
        ]);
    }
}
