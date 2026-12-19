<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LocalPosService;
use App\Services\LocalSnapshotService;
use App\Services\LocalSyncService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji sinkronisasi penjualan offline ke database regional: keberhasilan, idempotensi,
 * perubahan harga, dan stok pusat yang tidak cukup.
 */
class SinkronPenjualanTest extends TestCase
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
        $this->gudang = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 10, 'masuk', 'Stok awal');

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

        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function jualOffline(string $kunci, float $jumlah): void
    {
        app(LocalPosService::class)->jual($this->kasir->id, $kunci, [['product_id' => $this->produk, 'quantity' => $jumlah]], $jumlah * 11100);
    }

    private function sinkron(): array
    {
        return app(LocalSyncService::class)->kirimTertunda($this->koneksi, $this->koperasi, $this->unit, $this->gudang);
    }

    public function test_penjualan_offline_terkirim_ke_pusat_dan_jatah_kembali_utuh(): void
    {
        $this->jualOffline('SINKRON-1', 3);

        $hasil = $this->sinkron();

        $this->assertSame(['terkirim' => 1, 'tertunda' => 0], $hasil);
        $this->assertSame(1, DB::connection($this->koneksi)->table('sales')->count());
        $this->assertSame(0, DB::connection('kopdes_local')->table('local_sales')->whereNull('synced_at')->count());
        $this->assertSame(10.0, app(LocalPosService::class)->sisaJatah($this->produk));
    }

    public function test_waktu_transaksi_offline_tetap_waktu_asli_setelah_disinkronkan(): void
    {
        Carbon::setTestNow('2026-12-02 08:00:00');
        $this->jualOffline('SINKRON-WAKTU', 1);

        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->sinkron();

        $baris = DB::connection($this->koneksi)->table('sales')->first(['waktu_transaksi', 'created_at']);

        $this->assertSame('2026-12-02 08:00:00', (string) $baris->waktu_transaksi);
        $this->assertSame('2026-12-05 09:00:00', (string) $baris->created_at);
    }

    public function test_pengiriman_ulang_tidak_mencatat_penjualan_dua_kali(): void
    {
        $this->jualOffline('SINKRON-2', 2);
        $this->sinkron();

        // Simulasi pengiriman yang terputus setelah pusat menerima data, lalu diulang.
        DB::connection('kopdes_local')->table('local_sales')->update(['synced_at' => null]);
        $this->sinkron();

        $this->assertSame(1, DB::connection($this->koneksi)->table('sales')->count());
    }

    public function test_penjualan_ditahan_jika_harga_di_pusat_berubah(): void
    {
        $this->jualOffline('SINKRON-3', 2);

        app(ProductCatalogService::class)->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 12000, '2026-12-01');

        $hasil = $this->sinkron();

        $this->assertSame(['terkirim' => 0, 'tertunda' => 1], $hasil);
        $this->assertSame(0, DB::connection($this->koneksi)->table('sales')->count());
        $galat = DB::connection('kopdes_local')->table('local_sales')->value('sync_error');
        $this->assertStringContainsString('berubah', $galat);
    }

    public function test_penjualan_ditahan_jika_stok_pusat_tidak_cukup(): void
    {
        $this->jualOffline('SINKRON-4', 8);

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, -5, 'keluar', 'Pengeluaran lain');

        $hasil = $this->sinkron();

        $this->assertSame(['terkirim' => 0, 'tertunda' => 1], $hasil);
        $this->assertSame(0, DB::connection($this->koneksi)->table('sales')->count());
        $this->assertNotNull(DB::connection('kopdes_local')->table('local_sales')->value('sync_error'));
    }

    public function test_tombol_sinkron_di_layar_kasir_berjalan(): void
    {
        $this->jualOffline('SINKRON-5', 1);

        $this->actingAs($this->kasir)->post('/lokal/kasir/sinkron')
            ->assertRedirect(route('lokal.kasir'))
            ->assertSessionHas('sukses');

        $this->assertSame(1, DB::connection($this->koneksi)->table('sales')->count());
    }

    public function test_perintah_sinkron_otomatis_mengirim_penjualan_tertunda(): void
    {
        $this->jualOffline('SINKRON-6', 2);

        $this->artisan('kopdes:sinkron-tertunda', ['organisasi' => self::UJI_UNIT])
            ->assertSuccessful();

        $this->assertSame(1, DB::connection($this->koneksi)->table('sales')->count());
    }

    public function test_perintah_gagal_untuk_organisasi_tidak_dikenal(): void
    {
        $this->artisan('kopdes:sinkron-tertunda', ['organisasi' => '99999999-9999-4999-8999-999999999999'])
            ->assertFailed();
    }
}
