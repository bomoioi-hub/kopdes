<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockOpnameService;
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
 * Menguji stok opname di gudang unit: selisih lebih, selisih kurang, batch, dan izin.
 */
class StokOpnameTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

    private User $petugas;

    private User $induk;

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

        $idPetugas = $this->akunUji('Petugas Uji');
        $this->beriPeranUji($idPetugas, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->petugas = User::on('kopdes_national')->find($idPetugas);

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function saldo(): float
    {
        return app(StockService::class)->saldo($this->koneksi, $this->gudang, $this->produk);
    }

    private function stokAwal(float $jumlah): void
    {
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, $jumlah, 'masuk', 'Stok awal');
    }

    private function opname(): StockOpnameService
    {
        return app(StockOpnameService::class);
    }

    public function test_selisih_kurang_dicatat_sebagai_koreksi_dan_saldo_mengikuti_hitungan(): void
    {
        $this->stokAwal(10);

        $id = $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);
        $this->opname()->catatHitungan($this->petugas, $this->koneksi, $this->koperasi, $id, $this->produk, null, 8);
        $this->opname()->selesaikan($this->petugas, $this->koneksi, $this->koperasi, $id);

        $this->assertSame(8.0, $this->saldo());
        $this->assertSame(-2.0, (float) DB::connection($this->koneksi)->table('stock_movements')
            ->where('movement_type', 'koreksi')->value('quantity'));
        $this->assertSame('selesai', DB::connection($this->koneksi)->table('stock_opnames')->where('id', $id)->value('status'));
    }

    public function test_selisih_lebih_dicatat_sebagai_koreksi_masuk(): void
    {
        $this->stokAwal(10);

        $id = $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);
        $this->opname()->catatHitungan($this->petugas, $this->koneksi, $this->koperasi, $id, $this->produk, null, 12);
        $this->opname()->selesaikan($this->petugas, $this->koneksi, $this->koperasi, $id);

        $this->assertSame(12.0, $this->saldo());
    }

    public function test_opname_yang_belum_semua_dihitung_tidak_bisa_diselesaikan(): void
    {
        $this->stokAwal(10);
        $produkDua = app(ProductCatalogService::class)->tambahProduk($this->koneksi, $this->koperasi, 'BRG-002', 'Minyak', null, 'liter');
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $produkDua, 4, 'masuk', 'Stok awal minyak');

        $id = $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);
        $this->opname()->catatHitungan($this->petugas, $this->koneksi, $this->koperasi, $id, $this->produk, null, 10);

        $this->expectException(InvalidArgumentException::class);

        $this->opname()->selesaikan($this->petugas, $this->koneksi, $this->koperasi, $id);
    }

    public function test_opname_selesai_tidak_bisa_diubah_lagi(): void
    {
        $this->stokAwal(10);

        $id = $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);
        $this->opname()->catatHitungan($this->petugas, $this->koneksi, $this->koperasi, $id, $this->produk, null, 10);
        $this->opname()->selesaikan($this->petugas, $this->koneksi, $this->koperasi, $id);

        $this->expectException(InvalidArgumentException::class);

        $this->opname()->catatHitungan($this->petugas, $this->koneksi, $this->koperasi, $id, $this->produk, null, 9);
    }

    public function test_induk_tidak_bisa_memulai_opname_di_gudang_unit(): void
    {
        $this->stokAwal(10);

        $this->expectException(AuthorizationException::class);

        $this->opname()->mulai($this->induk, $this->koneksi, $this->koperasi, $this->gudang);
    }

    public function test_hanya_satu_opname_draft_per_gudang(): void
    {
        $this->stokAwal(10);

        $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);

        $this->expectException(InvalidArgumentException::class);

        $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);
    }

    public function test_selisih_dihitung_terhadap_saldo_terkini_bukan_saat_opname_dimulai(): void
    {
        $this->stokAwal(10);

        $id = $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);

        // Penjualan terjadi di tengah opname: saldo turun menjadi 7 sebelum hitungan selesai.
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -3, 'keluar', 'POS:tengah');

        $this->opname()->catatHitungan($this->petugas, $this->koneksi, $this->koperasi, $id, $this->produk, null, 7);
        $this->opname()->selesaikan($this->petugas, $this->koneksi, $this->koperasi, $id);

        $this->assertSame(7.0, $this->saldo());
        // Hitungan 7 sama dengan saldo terkini 7, jadi tidak ada koreksi yang dicatat.
        $this->assertSame(0, DB::connection($this->koneksi)->table('stock_movements')
            ->where('movement_type', 'koreksi')->count());
    }

    public function test_opname_per_batch_mengoreksi_batch_yang_tepat(): void
    {
        $stok = app(StockService::class);
        $idBatch = $stok->buatBatch($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 'B-OPN', '2026-12-30');
        $stok->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 6, 'masuk', 'Penerimaan', $idBatch);

        $id = $this->opname()->mulai($this->petugas, $this->koneksi, $this->koperasi, $this->gudang);
        $this->opname()->catatHitungan($this->petugas, $this->koneksi, $this->koperasi, $id, $this->produk, $idBatch, 4);
        $this->opname()->selesaikan($this->petugas, $this->koneksi, $this->koperasi, $id);

        $this->assertSame(4.0, $stok->saldoBatch($this->koneksi, $idBatch));
        $this->assertSame(4.0, $this->saldo());
    }
}
