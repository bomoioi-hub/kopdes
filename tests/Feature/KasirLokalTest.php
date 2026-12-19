<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar kasir lokal: pemeriksaan izin, penyegaran data, dan penjualan yang dibatasi sisa jatah.
 */
class KasirLokalTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $produk;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        config(['database.connections.kopdes_local.database' => ':memory:']);
        DB::purge('kopdes_local');
        Artisan::call('migrate', ['--database' => 'kopdes_local', '--path' => 'database/migrations/local']);

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $this->koperasi = app(RegionalCooperativeService::class)
            ->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = app(RegionalCooperativeService::class)
            ->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');

        DB::connection($this->koneksi)->table('stock_allocations')->insert([
            'cooperative_id' => $this->koperasi,
            'cooperative_unit_id' => $this->unit,
            'product_id' => $this->produk,
            'allocated_quantity' => 10,
            'ceiling_quantity' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function segarkanData(): void
    {
        $this->actingAs($this->kasir)->post('/lokal/kasir/segarkan')->assertRedirect(route('lokal.kasir'));
    }

    public function test_kasir_dengan_izin_melihat_produk_setelah_data_disegarkan(): void
    {
        $this->segarkanData();

        $this->actingAs($this->kasir)->get('/lokal/kasir')
            ->assertOk()
            ->assertSee('Beras')
            ->assertSee('Catat penjualan');
    }

    public function test_akun_tanpa_izin_penjualan_ditolak(): void
    {
        $idNasional = $this->akunUji('Nasional Uji');
        $this->beriPeranUji($idNasional, 'admin_nasional', 'national');
        $nasional = User::on('kopdes_national')->find($idNasional);

        $this->actingAs($nasional)->get('/lokal/kasir')->assertForbidden();
        $this->actingAs($nasional)->post('/lokal/kasir/jual', [])->assertForbidden();
    }

    public function test_penjualan_dari_layar_mengurangi_sisa_jatah(): void
    {
        $this->segarkanData();

        $this->actingAs($this->kasir)->post('/lokal/kasir/jual', [
            'kunci' => 'LAYAR-1',
            'jumlah' => [$this->produk => 4],
            'tunai' => 44400,
        ])->assertRedirect(route('lokal.kasir'))->assertSessionHas('sukses');

        $sisa = DB::connection('kopdes_local')->table('local_allocations')->value('sold_since_sync');
        $this->assertSame(4.0, (float) $sisa);
        $this->assertSame(1, DB::connection('kopdes_local')->table('local_sales')->count());
    }

    public function test_penjualan_melebihi_jatah_menampilkan_pesan_galat(): void
    {
        $this->segarkanData();

        $this->actingAs($this->kasir)->post('/lokal/kasir/jual', [
            'kunci' => 'LAYAR-2',
            'jumlah' => [$this->produk => 11],
            'tunai' => 122100,
        ])->assertSessionHasErrors(['jual']);

        $this->assertSame(0, DB::connection('kopdes_local')->table('local_sales')->count());
    }

    public function test_segarkan_gagal_jika_akun_tidak_berwenang(): void
    {
        $idNasional = $this->akunUji('Nasional Uji');
        $this->beriPeranUji($idNasional, 'admin_nasional', 'national');
        $nasional = User::on('kopdes_national')->find($idNasional);

        $this->actingAs($nasional)->post('/lokal/kasir/segarkan')->assertForbidden();
    }

    public function test_menu_kasir_muncul_untuk_kasir_unit(): void
    {
        $this->actingAs($this->kasir)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('lokal.kasir'));
    }
}
