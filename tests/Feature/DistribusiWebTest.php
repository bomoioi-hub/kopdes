<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DistribusiService;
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
 * Menguji layar distribusi: induk mengirim surat jalan, unit tujuan mencatat penerimaan, dan
 * unit lain atau akun tanpa izin tidak bisa melihat atau menerima surat jalan itu.
 */
class DistribusiWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private const UNIT_KEDUA = '55555555-5555-4555-8555-555555555555';

    private string $koneksi;

    private string $koperasi;

    private string $gudangInduk;

    private string $gudangUnit;

    private string $gudangUnitKedua;

    private string $produk;

    private User $induk;

    private User $kasir;

    private User $kasirKedua;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();
        $this->organisasiUji(self::UNIT_KEDUA, 'kopdes_unit', self::UJI_INDUK);

        $kop = app(RegionalCooperativeService::class);
        $this->koperasi = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $unitKedua = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UNIT_KEDUA, self::UJI_DESA, 'Unit Kedua');

        $katalog = app(ProductCatalogService::class);
        $this->gudangInduk = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Induk');
        $this->gudangUnit = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $unit);
        $this->gudangUnitKedua = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit Kedua', $unitKedua);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudangInduk, $this->produk, 50, 'masuk', 'Stok awal');

        $id = $this->akunUji('Induk Uji');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Kasir Kedua');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UNIT_KEDUA);
        $this->kasirKedua = User::on('kopdes_national')->find($id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function suratUji(float $jumlah = 20): string
    {
        return app(DistribusiService::class)->buatDanKirim($this->induk, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangUnit, [
            ['product_id' => $this->produk, 'quantity' => $jumlah],
        ]);
    }

    public function test_menu_distribusi_untuk_induk_dan_unit(): void
    {
        $this->actingAs($this->induk)->get('/dashboard')->assertSee(route('distribusi.pilih'));
        $this->actingAs($this->kasir)->get('/dashboard')->assertSee(route('distribusi.pilih'));
        $this->actingAs($this->kasir)->get(route('distribusi.pilih'))->assertRedirect(route('distribusi.daftar', self::UJI_UNIT));
    }

    public function test_induk_melihat_stok_gudang_dan_mengirim_surat_jalan(): void
    {
        $this->actingAs($this->induk)->get(route('distribusi.daftar', self::UJI_INDUK))
            ->assertOk()
            ->assertSee('Buat dan kirim surat jalan')
            ->assertSee('50');

        $this->actingAs($this->induk)->post(route('distribusi.kirim', self::UJI_INDUK), [
            'dari_gudang' => $this->gudangInduk,
            'ke_gudang' => $this->gudangUnit,
            'barang' => [$this->produk => 20],
        ])->assertRedirect();

        $stok = app(StockService::class);
        $this->assertSame(30.0, $stok->saldo($this->koneksi, $this->gudangInduk, $this->produk));
        $this->assertSame(0.0, $stok->saldo($this->koneksi, $this->gudangUnit, $this->produk));
        $this->assertSame('dikirim', DB::connection($this->koneksi)->table('delivery_notes')->value('status'));
    }

    public function test_kirim_melebihi_stok_ditolak(): void
    {
        $this->actingAs($this->induk)->post(route('distribusi.kirim', self::UJI_INDUK), [
            'dari_gudang' => $this->gudangInduk,
            'ke_gudang' => $this->gudangUnit,
            'barang' => [$this->produk => 51],
        ])->assertSessionHasErrors('kirim');

        $this->assertSame(0, DB::connection($this->koneksi)->table('delivery_notes')->count());
    }

    public function test_unit_tujuan_menerima_dan_stok_unit_bertambah(): void
    {
        $surat = $this->suratUji(20);

        $this->actingAs($this->kasir)->get(route('distribusi.daftar', self::UJI_UNIT))
            ->assertOk()
            ->assertSee('Dalam pengiriman');

        $this->actingAs($this->kasir)->post(route('distribusi.terima', [self::UJI_UNIT, $surat]))
            ->assertRedirect(route('distribusi.tampil', [self::UJI_UNIT, $surat]));

        $this->assertSame(20.0, app(StockService::class)->saldo($this->koneksi, $this->gudangUnit, $this->produk));
        $this->assertSame('diterima', DB::connection($this->koneksi)->table('delivery_notes')->where('id', $surat)->value('status'));
    }

    public function test_surat_jalan_tidak_bisa_diterima_dua_kali(): void
    {
        $surat = $this->suratUji(20);
        $this->actingAs($this->kasir)->post(route('distribusi.terima', [self::UJI_UNIT, $surat]));

        $this->actingAs($this->kasir)->post(route('distribusi.terima', [self::UJI_UNIT, $surat]))->assertSessionHasErrors('terima');

        $this->assertSame(20.0, app(StockService::class)->saldo($this->koneksi, $this->gudangUnit, $this->produk));
    }

    public function test_unit_lain_tidak_melihat_dan_tidak_bisa_menerima_surat_jalan_unit_ini(): void
    {
        $surat = $this->suratUji(20);

        $this->actingAs($this->kasirKedua)->get(route('distribusi.daftar', self::UNIT_KEDUA))
            ->assertOk()
            ->assertSee('Belum ada surat jalan');
        $this->actingAs($this->kasirKedua)->get(route('distribusi.tampil', [self::UNIT_KEDUA, $surat]))->assertNotFound();
        $this->actingAs($this->kasirKedua)->post(route('distribusi.terima', [self::UNIT_KEDUA, $surat]))->assertNotFound();
        $this->actingAs($this->kasirKedua)->get(route('distribusi.daftar', self::UJI_UNIT))->assertForbidden();

        $this->assertSame('dikirim', DB::connection($this->koneksi)->table('delivery_notes')->where('id', $surat)->value('status'));
    }

    public function test_unit_tidak_bisa_mengirim_dan_induk_tidak_mencatat_penerimaan_dari_layarnya(): void
    {
        $surat = $this->suratUji(20);

        $this->actingAs($this->kasir)->get(route('distribusi.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->kasir)->post(route('distribusi.kirim', self::UJI_INDUK), [
            'dari_gudang' => $this->gudangInduk, 'ke_gudang' => $this->gudangUnit, 'barang' => [$this->produk => 1],
        ])->assertForbidden();
        $this->actingAs($this->induk)->post(route('distribusi.terima', [self::UJI_INDUK, $surat]))->assertForbidden();
    }
}
