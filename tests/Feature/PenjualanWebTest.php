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
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar penjualan dan retur: unit mencatat retur sebagian, induk membatalkan sisa transaksi,
 * kasir tidak bisa membatalkan, dan penjualan unit lain tidak bisa dibuka.
 */
class PenjualanWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudangUnit;

    private string $produk;

    private User $kasir;

    private User $kasirLain;

    private User $induk;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $kop = app(RegionalCooperativeService::class);
        $this->koperasi = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $koperasiLain = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');
        $kop->tambahUnit($this->koneksi, $koperasiLain, self::UJI_UNIT_LAIN, self::UJI_DESA, 'Unit Lain');

        $katalog = app(ProductCatalogService::class);
        $this->gudangUnit = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudangUnit, $this->produk, 20, 'masuk', 'Stok awal');

        $id = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Kasir Lain');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT_LAIN);
        $this->kasirLain = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Induk Uji');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function jual(float $jumlah = 5): string
    {
        return app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudangUnit, $this->kasir, 'KUNCI-'.uniqid(),
            [['product_id' => $this->produk, 'quantity' => $jumlah]], [['method' => 'tunai', 'amount' => 10000 * $jumlah]]
        );
    }

    private function baris(string $penjualan): int
    {
        return (int) DB::connection($this->koneksi)->table('sale_items')->where('sale_id', $penjualan)->value('id');
    }

    private function saldo(): float
    {
        return app(StockService::class)->saldo($this->koneksi, $this->gudangUnit, $this->produk);
    }

    public function test_menu_untuk_unit_dan_induk_serta_daftar_penjualan(): void
    {
        $this->jual();

        $this->actingAs($this->kasir)->get('/dashboard')->assertSee(route('penjualan.pilih'));
        $this->actingAs($this->induk)->get('/dashboard')->assertSee(route('penjualan.pilih'));
        $this->actingAs($this->kasir)->get(route('penjualan.daftar', self::UJI_UNIT))->assertOk()->assertSee('50.000,00')->assertSee('Kasir Uji');
        $this->actingAs($this->induk)->get(route('penjualan.daftar', self::UJI_INDUK))->assertOk()->assertSee('Unit Uji');
    }

    public function test_unit_mencatat_retur_sebagian_dan_stok_kembali(): void
    {
        $penjualan = $this->jual(5);

        $this->actingAs($this->kasir)->post(route('penjualan.retur', [self::UJI_UNIT, $penjualan]), [
            'retur' => [$this->baris($penjualan) => 2], 'alasan' => 'Kemasan rusak',
        ])->assertRedirect(route('penjualan.tampil', [self::UJI_UNIT, $penjualan]));

        $this->assertSame(17.0, $this->saldo());
        $this->assertSame('retur_sebagian', DB::connection($this->koneksi)->table('sales')->where('id', $penjualan)->value('status'));
        $this->actingAs($this->kasir)->get(route('penjualan.tampil', [self::UJI_UNIT, $penjualan]))->assertSee('Kemasan rusak')->assertSee('20.000,00');
    }

    public function test_retur_melebihi_sisa_atau_tanpa_alasan_ditolak(): void
    {
        $penjualan = $this->jual(5);

        $this->actingAs($this->kasir)->post(route('penjualan.retur', [self::UJI_UNIT, $penjualan]), ['retur' => [$this->baris($penjualan) => 6], 'alasan' => 'Salah hitung'])
            ->assertSessionHasErrors('retur');
        $this->actingAs($this->kasir)->post(route('penjualan.retur', [self::UJI_UNIT, $penjualan]), ['retur' => [$this->baris($penjualan) => 1], 'alasan' => ''])
            ->assertSessionHasErrors('alasan');

        $this->assertSame(15.0, $this->saldo());
    }

    public function test_induk_membatalkan_sisa_penjualan(): void
    {
        $penjualan = $this->jual(5);

        $this->actingAs($this->induk)->post(route('penjualan.batal', [self::UJI_INDUK, $penjualan]), ['alasan' => 'Transaksi ganda'])
            ->assertRedirect(route('penjualan.tampil', [self::UJI_INDUK, $penjualan]));

        $this->assertSame(20.0, $this->saldo());
        $this->assertSame('dibatalkan', DB::connection($this->koneksi)->table('sales')->where('id', $penjualan)->value('status'));
    }

    public function test_kasir_tidak_bisa_membatalkan_dan_induk_tidak_mencatat_retur(): void
    {
        $penjualan = $this->jual(5);

        $this->actingAs($this->kasir)->post(route('penjualan.batal', [self::UJI_UNIT, $penjualan]), ['alasan' => 'Coba'])->assertForbidden();
        $this->actingAs($this->kasir)->get(route('penjualan.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->induk)->post(route('penjualan.retur', [self::UJI_INDUK, $penjualan]), ['retur' => [$this->baris($penjualan) => 1], 'alasan' => 'Coba'])->assertForbidden();

        $this->assertSame(15.0, $this->saldo());
    }

    public function test_penjualan_unit_lain_tidak_bisa_dibuka(): void
    {
        $penjualan = $this->jual(5);

        $this->actingAs($this->kasirLain)->get(route('penjualan.daftar', self::UJI_UNIT))->assertForbidden();
        $this->actingAs($this->kasirLain)->get(route('penjualan.tampil', [self::UJI_UNIT_LAIN, $penjualan]))->assertNotFound();
        $this->actingAs($this->kasirLain)->post(route('penjualan.retur', [self::UJI_UNIT_LAIN, $penjualan]), ['retur' => [$this->baris($penjualan) => 1], 'alasan' => 'Coba'])->assertNotFound();
    }
}
