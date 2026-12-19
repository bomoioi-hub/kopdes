<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockAllocationService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar jatah stok: induk menetapkan batas dan memutuskan pengajuan, unit mengajukan kenaikan
 * sampai batas, dan pengajuan koperasi lain tidak bisa diputuskan dari alamat sendiri.
 */
class JatahStokWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $produk;

    private string $produkLain;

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

        $kop = app(RegionalCooperativeService::class);
        $this->koperasi = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $koperasiLain = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');

        $katalog = app(ProductCatalogService::class);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $this->produkLain = $katalog->tambahProduk($this->koneksi, $koperasiLain, 'BRG-001', 'Beras Lain', null, 'kg');

        $id = $this->akunUji('Induk Uji');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Induk Lain');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $this->indukLain = User::on('kopdes_national')->find($id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function alokasi(): ?object
    {
        return DB::connection($this->koneksi)->table('stock_allocations')->where('cooperative_unit_id', $this->unit)->where('product_id', $this->produk)->first();
    }

    public function test_menu_jatah_untuk_induk_dan_unit(): void
    {
        $this->actingAs($this->induk)->get('/dashboard')->assertSee(route('jatah.pilih'));
        $this->actingAs($this->kasir)->get('/dashboard')->assertSee(route('jatah.pilih'));
    }

    public function test_alur_batas_pengajuan_dan_persetujuan(): void
    {
        $this->actingAs($this->induk)->post(route('jatah.batas', self::UJI_INDUK), [
            'unit_id' => $this->unit, 'product_id' => $this->produk, 'batas' => 50,
        ])->assertRedirect();
        $this->assertSame(50.0, (float) $this->alokasi()->ceiling_quantity);

        $this->actingAs($this->kasir)->post(route('jatah.ajukan', self::UJI_UNIT), ['product_id' => $this->produk, 'tambahan' => 30])
            ->assertRedirect(route('jatah.daftar', self::UJI_UNIT));

        $this->actingAs($this->kasir)->get(route('jatah.daftar', self::UJI_UNIT))->assertOk()->assertSee('Menunggu');

        $pengajuan = DB::connection($this->koneksi)->table('approval_requests')->value('id');
        $this->actingAs($this->induk)->get(route('jatah.daftar', self::UJI_INDUK))->assertOk()->assertSee('Kasir Uji');
        $this->actingAs($this->induk)->post(route('jatah.putuskan', [self::UJI_INDUK, $pengajuan]), ['keputusan' => 'setuju'])
            ->assertRedirect(route('jatah.daftar', self::UJI_INDUK));

        $this->assertSame(30.0, (float) $this->alokasi()->allocated_quantity);
        $this->actingAs($this->kasir)->get(route('jatah.daftar', self::UJI_UNIT))->assertSee('Disetujui');
    }

    public function test_pengajuan_melebihi_batas_ditolak(): void
    {
        app(StockAllocationService::class)->tetapkanBatas($this->induk, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);

        $this->actingAs($this->kasir)->post(route('jatah.ajukan', self::UJI_UNIT), ['product_id' => $this->produk, 'tambahan' => 21])
            ->assertSessionHasErrors('jatah');

        $this->assertSame(0, DB::connection($this->koneksi)->table('approval_requests')->count());
    }

    public function test_pengajuan_ditolak_tidak_menambah_jatah(): void
    {
        $layanan = app(StockAllocationService::class);
        $layanan->tetapkanBatas($this->induk, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);
        $pengajuan = $layanan->ajukanKenaikan($this->kasir, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 10);

        $this->actingAs($this->induk)->post(route('jatah.putuskan', [self::UJI_INDUK, $pengajuan]), ['keputusan' => 'tolak']);

        $this->assertSame(0.0, (float) $this->alokasi()->allocated_quantity);
        $this->assertSame('ditolak', DB::connection($this->koneksi)->table('approval_requests')->where('id', $pengajuan)->value('status'));
    }

    public function test_batas_untuk_produk_koperasi_lain_ditolak(): void
    {
        $this->actingAs($this->induk)->post(route('jatah.batas', self::UJI_INDUK), [
            'unit_id' => $this->unit, 'product_id' => $this->produkLain, 'batas' => 50,
        ])->assertSessionHasErrors('jatah');

        $this->assertSame(0, DB::connection($this->koneksi)->table('stock_allocations')->count());
    }

    public function test_peran_yang_salah_ditolak(): void
    {
        $this->actingAs($this->kasir)->get(route('jatah.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->kasir)->post(route('jatah.batas', self::UJI_INDUK), ['unit_id' => $this->unit, 'product_id' => $this->produk, 'batas' => 99])->assertForbidden();
        $this->actingAs($this->indukLain)->get(route('jatah.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->induk)->post(route('jatah.ajukan', self::UJI_INDUK), ['product_id' => $this->produk, 'tambahan' => 1])->assertForbidden();
    }

    public function test_pengajuan_koperasi_lain_tidak_bisa_diputuskan_dari_alamat_sendiri(): void
    {
        $layanan = app(StockAllocationService::class);
        $layanan->tetapkanBatas($this->induk, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 20);
        $pengajuan = $layanan->ajukanKenaikan($this->kasir, $this->koneksi, $this->koperasi, $this->unit, $this->produk, 10);

        $this->actingAs($this->indukLain)->post(route('jatah.putuskan', [self::UJI_INDUK_LAIN, $pengajuan]), ['keputusan' => 'setuju'])->assertNotFound();

        $this->assertSame('pending', DB::connection($this->koneksi)->table('approval_requests')->where('id', $pengajuan)->value('status'));
    }
}
