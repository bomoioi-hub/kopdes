<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AnggotaService;
use App\Services\DistribusiService;
use App\Services\JurnalService;
use App\Services\LaporanKeuanganService;
use App\Services\PengadaanService;
use App\Services\PosSaleService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\SaleReturnService;
use App\Services\SimpananService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji jurnal berpasangan ganda, neraca, dan laba rugi yang dihasilkan dari transaksi nyata.
 */
class AkuntansiLaporanTest extends TestCase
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

    private User $indukLain;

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
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');
        $this->pemasok = $katalog->tambahPemasok($this->koneksi, $this->koperasi, 'Pemasok Uji');

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);

        $idLain = $this->akunUji('Induk Lain Uji');
        $this->beriPeranUji($idLain, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $this->indukLain = User::on('kopdes_national')->find($idLain);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Membeli 10 kg seharga 8.000 per kg, lalu mengirimkannya ke gudang unit.
     */
    private function stokKeUnit(): void
    {
        $pengadaan = app(PengadaanService::class);
        $pesanan = $pengadaan->buatPesanan($this->induk, $this->koneksi, $this->koperasi, $this->pemasok, [
            ['product_id' => $this->produk, 'quantity' => 10, 'unit_cost' => 8000],
        ]);
        $itemId = (int) DB::connection($this->koneksi)->table('purchase_order_items')->where('purchase_order_id', $pesanan)->value('id');

        $pengadaan->terimaBarang($this->induk, $this->koneksi, $this->koperasi, $pesanan, $this->gudangInduk, [
            ['item_id' => $itemId, 'quantity' => 10, 'kode_batch' => 'B-1', 'kedaluwarsa' => null],
        ]);

        $suratJalan = app(DistribusiService::class)->buatDanKirim($this->induk, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangUnit, [
            ['product_id' => $this->produk, 'quantity' => 10],
        ]);
        app(DistribusiService::class)->terimaSuratJalan($this->kasir, $this->koneksi, $this->koperasi, $suratJalan);
    }

    private function jual(float $jumlah): string
    {
        return app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudangUnit, $this->kasir,
            'KUNCI-'.uniqid(),
            [['product_id' => $this->produk, 'quantity' => $jumlah]],
            [['method' => 'tunai', 'amount' => 10000 * $jumlah]]
        );
    }

    private function neraca(?User $siapa = null): array
    {
        return app(LaporanKeuanganService::class)->neraca($siapa ?? $this->induk, $this->koneksi, $this->koperasi, '2026-12-05');
    }

    private function saldoAkun(array $daftar, string $kode): float
    {
        foreach ($daftar as $baris) {
            if ($baris['kode'] === $kode) {
                return $baris['saldo'];
            }
        }

        return 0.0;
    }

    public function test_penjualan_setelah_pembelian_membuat_neraca_seimbang(): void
    {
        $this->stokKeUnit();
        $this->jual(2);

        $neraca = $this->neraca();

        // Kas 20.000 dan persediaan 64.000 (80.000 dikurangi HPP 16.000) sama dengan utang 80.000 ditambah laba 4.000.
        $this->assertSame(84000.0, $neraca['total_aset']);
        $this->assertSame(84000.0, $neraca['total_pasiva']);
        $this->assertTrue($neraca['seimbang']);
        $this->assertSame(4000.0, $neraca['laba_tahun_berjalan']);
    }

    public function test_laba_rugi_menampilkan_pendapatan_dan_hpp_penjualan(): void
    {
        $this->stokKeUnit();
        $this->jual(2);

        $labaRugi = app(LaporanKeuanganService::class)->labaRugi($this->induk, $this->koneksi, $this->koperasi, '2026-12-01', '2026-12-05');

        $this->assertSame(20000.0, $labaRugi['total_pendapatan']);
        $this->assertSame(16000.0, $labaRugi['total_beban']);
        $this->assertSame(4000.0, $labaRugi['laba_bersih']);
    }

    public function test_retur_membalik_pendapatan_dan_hpp_serta_neraca_tetap_seimbang(): void
    {
        $this->stokKeUnit();
        $idPenjualan = $this->jual(2);
        $idBaris = (int) DB::connection($this->koneksi)->table('sale_items')->where('sale_id', $idPenjualan)->value('id');

        app(SaleReturnService::class)->retur($this->kasir, $this->koneksi, $this->koperasi, $idPenjualan, [$idBaris => 1], 'Barang rusak');

        $neraca = $this->neraca();

        $this->assertSame(82000.0, $neraca['total_aset']);
        $this->assertTrue($neraca['seimbang']);
        $this->assertSame(2000.0, $neraca['laba_tahun_berjalan']);
    }

    public function test_setoran_simpanan_pokok_masuk_ke_modal_anggota(): void
    {
        $anggota = app(AnggotaService::class)->daftarkan($this->kasir, $this->koneksi, $this->koperasi, $this->unit, 'Siti Aminah');
        app(SimpananService::class)->catat($this->kasir, $this->koneksi, $this->koperasi, $anggota, 'simpanan_pokok', 'setoran', 100000);

        $neraca = $this->neraca();

        $this->assertSame(100000.0, $this->saldoAkun($neraca['modal'], '3-1000'));
        $this->assertSame(100000.0, $neraca['total_aset']);
        $this->assertTrue($neraca['seimbang']);
    }

    public function test_jurnal_yang_tidak_seimbang_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(JurnalService::class)->catat($this->koneksi, $this->koperasi, 'Uji', null, [
            ['akun' => '1-1000', 'debit' => 100],
            ['akun' => '4-1000', 'kredit' => 90],
        ]);
    }

    public function test_akun_yang_tidak_dikenal_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(JurnalService::class)->catat($this->koneksi, $this->koperasi, 'Uji', null, [
            ['akun' => '9-9999', 'debit' => 100],
            ['akun' => '4-1000', 'kredit' => 100],
        ]);
    }

    public function test_baris_berisi_debit_dan_kredit_sekaligus_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(JurnalService::class)->catat($this->koneksi, $this->koperasi, 'Uji', null, [
            ['akun' => '1-1000', 'debit' => 100, 'kredit' => 100],
            ['akun' => '4-1000', 'kredit' => 100],
        ]);
    }

    public function test_kasir_tidak_bisa_melihat_neraca(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->neraca($this->kasir);
    }

    public function test_induk_dari_koperasi_lain_tidak_bisa_melihat_neraca(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->neraca($this->indukLain);
    }
}
