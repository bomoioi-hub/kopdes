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
 * Menguji batch, tanggal kedaluwarsa, dan urutan pengambilan FEFO pada penjualan.
 */
class BatchKedaluwarsaTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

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
        $this->gudang = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function batch(string $kode, ?string $kedaluwarsa, float $jumlah): string
    {
        $stok = app(StockService::class);
        $id = $stok->buatBatch($this->koneksi, $this->koperasi, $this->gudang, $this->produk, $kode, $kedaluwarsa);
        $stok->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, $jumlah, 'masuk', 'Penerimaan '.$kode, $id);

        return $id;
    }

    private function jual(float $jumlah): string
    {
        return app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudang, $this->kasir,
            'KUNCI-'.uniqid(),
            [['product_id' => $this->produk, 'quantity' => $jumlah]],
            [['method' => 'tunai', 'amount' => 10000 * $jumlah]]
        );
    }

    private function saldoBatch(string $id): float
    {
        return app(StockService::class)->saldoBatch($this->koneksi, $id);
    }

    public function test_penjualan_mengambil_batch_paling_cepat_kedaluwarsa_lebih_dulu(): void
    {
        $bNanti = $this->batch('B-NANTI', '2026-12-20', 5);
        $bCepat = $this->batch('B-CEPAT', '2026-12-10', 2);

        $this->jual(3);

        $this->assertSame(0.0, $this->saldoBatch($bCepat));
        $this->assertSame(4.0, $this->saldoBatch($bNanti));
    }

    public function test_batch_sudah_kedaluwarsa_tidak_dijual(): void
    {
        $bLewat = $this->batch('B-LEWAT', '2026-12-01', 5);

        try {
            $this->jual(1);
            $this->fail('Seharusnya ditolak karena hanya ada batch yang sudah kedaluwarsa.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(5.0, $this->saldoBatch($bLewat));
            $this->assertSame(0, DB::connection($this->koneksi)->table('sales')->count());
        }
    }

    public function test_batch_kedaluwarsa_dilewati_dan_penjualan_memakai_batch_yang_masih_berlaku(): void
    {
        $bLewat = $this->batch('B-LEWAT', '2026-12-01', 5);
        $bBerlaku = $this->batch('B-BERLAKU', '2026-12-30', 5);

        $this->jual(2);

        $this->assertSame(5.0, $this->saldoBatch($bLewat));
        $this->assertSame(3.0, $this->saldoBatch($bBerlaku));
    }

    public function test_batch_tanpa_tanggal_kedaluwarsa_dijual_setelah_batch_yang_punya_tanggal(): void
    {
        $bTanpaTanggal = $this->batch('B-TANPA', null, 5);
        $bBertanggal = $this->batch('B-BERTANGGAL', '2027-01-15', 2);

        $this->jual(3);

        $this->assertSame(0.0, $this->saldoBatch($bBertanggal));
        $this->assertSame(4.0, $this->saldoBatch($bTanpaTanggal));
    }

    public function test_kode_batch_ganda_untuk_produk_yang_sama_ditolak(): void
    {
        $this->batch('B-SAMA', '2026-12-20', 1);

        $this->expectException(InvalidArgumentException::class);

        app(StockService::class)->buatBatch($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 'B-SAMA', '2026-12-25');
    }

    public function test_batch_dari_gudang_lain_ditolak_saat_mencatat_pergerakan(): void
    {
        $idBatch = $this->batch('B-SATU', '2026-12-20', 3);

        $katalog = app(ProductCatalogService::class);
        $gudangLain = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Lain', $this->unit);

        $this->expectException(InvalidArgumentException::class);

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $gudangLain, $this->produk, 1, 'masuk', null, $idBatch);
    }
}
