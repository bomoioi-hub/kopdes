<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockAllocationService;
use App\Services\StockService;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji pergerakan stok, jatah unit, batas, dan persetujuan kenaikan di database regional uji.
 */
class InventoriTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $koperasiLain;

    private string $unit;

    private string $gudang;

    private string $produk;

    private User $induk;

    private User $pengurusUnit;

    private User $indukLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $koperasi = app(RegionalCooperativeService::class);
        $this->koperasi = $koperasi->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->koperasiLain = $koperasi->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');
        $this->unit = $koperasi->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->gudang = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Utama');
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');

        $this->induk = $this->penggunaDengan('Induk Uji', 'admin_kopdes_induk', self::UJI_INDUK);
        $this->pengurusUnit = $this->penggunaDengan('Pengurus Unit', 'admin_unit', self::UJI_UNIT);
        $this->indukLain = $this->penggunaDengan('Induk Lain', 'admin_kopdes_induk', self::UJI_INDUK_LAIN);
    }

    private function penggunaDengan(string $nama, string $peran, string $organisasi): User
    {
        $id = $this->akunUji($nama);
        $this->beriPeranUji($id, $peran, 'organization', $organisasi);

        return User::on('kopdes_national')->find($id);
    }

    private function stok(): StockService
    {
        return app(StockService::class);
    }

    private function alokasi(): StockAllocationService
    {
        return app(StockAllocationService::class);
    }

    private function jatahUnit(): object
    {
        return DB::connection($this->koneksi)->table('stock_allocations')
            ->where('cooperative_unit_id', $this->unit)->where('product_id', $this->produk)->first();
    }

    private function bukaBatas(float $batas): void
    {
        $this->alokasi()->tetapkanBatas($this->induk, $this->koneksi, $this->koperasi, $this->unit, $this->produk, $batas);
    }

    public function test_barang_masuk_dan_keluar_mengubah_saldo(): void
    {
        $this->stok()->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 100, 'masuk', 'PO-001');
        $this->stok()->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -30, 'keluar', 'SJ-001');

        $this->assertSame(70.0, $this->stok()->saldo($this->koneksi, $this->gudang, $this->produk));
    }

    public function test_keluar_melebihi_saldo_ditolak_dan_saldo_tidak_berubah(): void
    {
        $this->stok()->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 10, 'masuk');

        try {
            $this->stok()->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -11, 'keluar');
            $this->fail('Seharusnya ditolak karena stok tidak cukup.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(10.0, $this->stok()->saldo($this->koneksi, $this->gudang, $this->produk));
        }
    }

    public function test_jumlah_nol_dan_arah_yang_salah_ditolak(): void
    {
        $layanan = $this->stok();

        foreach ([[0.0, 'masuk'], [-5.0, 'masuk'], [5.0, 'keluar']] as [$jumlah, $tipe]) {
            try {
                $layanan->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, $jumlah, $tipe);
                $this->fail("Seharusnya ditolak: jumlah {$jumlah} tipe {$tipe}");
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_gudang_koperasi_lain_tidak_bisa_dipakai(): void
    {
        $katalog = app(ProductCatalogService::class);
        $gudangLain = $katalog->tambahGudang($this->koneksi, $this->koperasiLain, 'Gudang Lain');

        $this->expectException(InvalidArgumentException::class);

        $this->stok()->catat($this->koneksi, $this->koperasi, $gudangLain, $this->produk, 5, 'masuk');
    }

    public function test_induk_menetapkan_batas_jatah_unit(): void
    {
        $this->bukaBatas(50);

        $this->assertSame('50.000', $this->jatahUnit()->ceiling_quantity);
    }

    public function test_unit_tidak_boleh_menetapkan_batas(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->alokasi()->tetapkanBatas($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 50);
    }

    public function test_pengajuan_melebihi_batas_ditolak(): void
    {
        $this->bukaBatas(50);

        $this->expectException(InvalidArgumentException::class);

        $this->alokasi()->ajukanKenaikan($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 60);
    }

    public function test_pengajuan_dalam_batas_menunggu_keputusan_dan_jatah_belum_berubah(): void
    {
        $this->bukaBatas(50);

        $idPengajuan = $this->alokasi()->ajukanKenaikan($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);

        $this->assertSame('pending', DB::connection($this->koneksi)->table('approval_requests')->where('id', $idPengajuan)->value('status'));
        $this->assertSame('0.000', $this->jatahUnit()->allocated_quantity);
    }

    public function test_persetujuan_induk_menambah_jatah(): void
    {
        $this->bukaBatas(50);
        $idPengajuan = $this->alokasi()->ajukanKenaikan($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);

        $this->alokasi()->putuskan($this->induk, $this->koneksi, $idPengajuan, true);

        $this->assertSame('20.000', $this->jatahUnit()->allocated_quantity);
        $this->assertSame('disetujui', DB::connection($this->koneksi)->table('approval_requests')->where('id', $idPengajuan)->value('status'));
    }

    public function test_penolakan_tidak_mengubah_jatah(): void
    {
        $this->bukaBatas(50);
        $idPengajuan = $this->alokasi()->ajukanKenaikan($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);

        $this->alokasi()->putuskan($this->induk, $this->koneksi, $idPengajuan, false);

        $this->assertSame('0.000', $this->jatahUnit()->allocated_quantity);
        $this->assertSame('ditolak', DB::connection($this->koneksi)->table('approval_requests')->where('id', $idPengajuan)->value('status'));
    }

    public function test_pengajuan_yang_sudah_diputuskan_tidak_bisa_diputuskan_lagi(): void
    {
        $this->bukaBatas(50);
        $idPengajuan = $this->alokasi()->ajukanKenaikan($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);
        $this->alokasi()->putuskan($this->induk, $this->koneksi, $idPengajuan, true);

        $this->expectException(InvalidArgumentException::class);

        $this->alokasi()->putuskan($this->induk, $this->koneksi, $idPengajuan, true);
    }

    public function test_induk_koperasi_lain_tidak_bisa_memutuskan(): void
    {
        $this->bukaBatas(50);
        $idPengajuan = $this->alokasi()->ajukanKenaikan($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);

        $this->expectException(AuthorizationException::class);

        $this->alokasi()->putuskan($this->indukLain, $this->koneksi, $idPengajuan, true);
    }

    public function test_persetujuan_tidak_boleh_melewati_batas_yang_baru_diturunkan(): void
    {
        $this->bukaBatas(50);
        $idPengajuan = $this->alokasi()->ajukanKenaikan($this->pengurusUnit, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 40);

        $this->alokasi()->tetapkanBatas($this->induk, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 30);

        $this->expectException(InvalidArgumentException::class);

        $this->alokasi()->putuskan($this->induk, $this->koneksi, $idPengajuan, true);
    }
}
