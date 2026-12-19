<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockOpnameService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar stok opname: mulai, simpan hitungan, selesaikan dengan koreksi stok,
 * dan penolakan untuk akun tanpa izin atau opname unit lain.
 */
class StokOpnameWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $gudangUnit;

    private string $gudangUnitLain;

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
        $unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $koperasiLain = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');
        $unitLain = $kop->tambahUnit($this->koneksi, $koperasiLain, self::UJI_UNIT_LAIN, self::UJI_DESA, 'Unit Lain');

        $katalog = app(ProductCatalogService::class);
        $this->gudangUnit = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $unit);
        $this->gudangUnitLain = $katalog->tambahGudang($this->koneksi, $koperasiLain, 'Gudang Unit Lain', $unitLain);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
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

    private function itemOpname(string $opname): int
    {
        return (int) DB::connection($this->koneksi)->table('stock_opname_items')->where('stock_opname_id', $opname)->value('id');
    }

    public function test_menu_opname_hanya_untuk_unit(): void
    {
        $this->actingAs($this->kasir)->get('/dashboard')->assertSee(route('opname.pilih'));
        $this->actingAs($this->induk)->get('/dashboard')->assertDontSee(route('opname.pilih'));
    }

    public function test_alur_mulai_hitung_dan_selesaikan_mencatat_koreksi(): void
    {
        $this->actingAs($this->kasir)->post(route('opname.mulai', self::UJI_UNIT), ['gudang_id' => $this->gudangUnit])->assertRedirect();
        $opname = DB::connection($this->koneksi)->table('stock_opnames')->value('id');

        $this->actingAs($this->kasir)->get(route('opname.tampil', [self::UJI_UNIT, $opname]))->assertOk()->assertSee('Beras')->assertSee('20');

        $this->actingAs($this->kasir)->post(route('opname.hitung', [self::UJI_UNIT, $opname]), ['hitung' => [$this->itemOpname($opname) => 18]])
            ->assertRedirect(route('opname.tampil', [self::UJI_UNIT, $opname]));

        $this->actingAs($this->kasir)->post(route('opname.selesai', [self::UJI_UNIT, $opname]))
            ->assertRedirect(route('opname.tampil', [self::UJI_UNIT, $opname]));

        $this->assertSame(18.0, app(StockService::class)->saldo($this->koneksi, $this->gudangUnit, $this->produk));
        $this->assertSame('-2', rtrim(rtrim((string) DB::connection($this->koneksi)->table('stock_opname_items')->where('stock_opname_id', $opname)->value('difference'), '0'), '.'));
        $this->actingAs($this->kasir)->get(route('opname.tampil', [self::UJI_UNIT, $opname]))->assertSee('Selesai')->assertDontSee('Simpan hitungan');
    }

    public function test_selesaikan_sebelum_semua_dihitung_ditolak(): void
    {
        $opname = app(StockOpnameService::class)->mulai($this->kasir, $this->koneksi, $this->koperasi, $this->gudangUnit);

        $this->actingAs($this->kasir)->post(route('opname.selesai', [self::UJI_UNIT, $opname]))->assertSessionHasErrors('opname');

        $this->assertSame('draft', DB::connection($this->koneksi)->table('stock_opnames')->where('id', $opname)->value('status'));
    }

    public function test_opname_kedua_di_gudang_yang_sama_ditolak(): void
    {
        app(StockOpnameService::class)->mulai($this->kasir, $this->koneksi, $this->koperasi, $this->gudangUnit);

        $this->actingAs($this->kasir)->post(route('opname.mulai', self::UJI_UNIT), ['gudang_id' => $this->gudangUnit])->assertSessionHasErrors('opname');
    }

    public function test_akun_tanpa_izin_dan_gudang_atau_opname_unit_lain_ditolak(): void
    {
        $opname = app(StockOpnameService::class)->mulai($this->kasir, $this->koneksi, $this->koperasi, $this->gudangUnit);

        $this->actingAs($this->induk)->get(route('opname.daftar', self::UJI_UNIT))->assertForbidden();
        $this->actingAs($this->kasirLain)->get(route('opname.daftar', self::UJI_UNIT))->assertForbidden();
        $this->actingAs($this->kasirLain)->get(route('opname.tampil', [self::UJI_UNIT_LAIN, $opname]))->assertNotFound();
        $this->actingAs($this->kasirLain)->post(route('opname.selesai', [self::UJI_UNIT_LAIN, $opname]))->assertNotFound();
        $this->actingAs($this->kasir)->post(route('opname.mulai', self::UJI_UNIT), ['gudang_id' => $this->gudangUnitLain])->assertNotFound();
    }
}
