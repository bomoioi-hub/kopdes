<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LocalPosService;
use App\Services\LocalSnapshotService;
use App\Services\LocalSyncService;
use App\Services\PosSaleService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\RekonsiliasiService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji rekonsiliasi: setiap penjualan dikelompokkan sebagai cocok, total berbeda, belum terkirim,
 * hilang di pusat, atau hanya di pusat, dan proses pembandingan tidak mengubah data apa pun.
 */
class RekonsiliasiTest extends TestCase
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

        $this->koperasi = app(RegionalCooperativeService::class)->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = app(RegionalCooperativeService::class)->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');
        $this->gudang = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);

        DB::connection($this->koneksi)->table('stock_allocations')->insert([
            'cooperative_id' => $this->koperasi,
            'cooperative_unit_id' => $this->unit,
            'product_id' => $this->produk,
            'allocated_quantity' => 20,
            'ceiling_quantity' => 40,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 20, 'masuk', 'Stok awal');

        $idKasir = $this->akunUji('Kasir Rekon');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);

        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_setiap_penjualan_dikelompokkan_dengan_benar(): void
    {
        $pos = app(LocalPosService::class);
        $barang = fn (int $jumlah) => [['product_id' => $this->produk, 'quantity' => $jumlah]];

        // Dua penjualan terkirim: satu nanti diubah totalnya di pusat, satu tetap sama.
        $pos->jual($this->kasir->id, 'REK-1', $barang(2), 100000);
        $pos->jual($this->kasir->id, 'REK-3', $barang(1), 100000);
        app(LocalSyncService::class)->kirimTertunda($this->koneksi, $this->koperasi, $this->unit, $this->gudang);

        DB::connection($this->koneksi)->table('sales')->where('idempotency_key', 'REK-1')->update(['total' => 1]);

        // Satu penjualan belum terkirim.
        $pos->jual($this->kasir->id, 'REK-2', $barang(1), 100000);

        // Satu penjualan ditandai tersinkron di lokal, padahal pusat tidak memilikinya.
        $pos->jual($this->kasir->id, 'REK-5', $barang(1), 100000);
        DB::connection('kopdes_local')->table('local_sales')->where('idempotency_key', 'REK-5')->update(['synced_at' => now()]);

        // Satu penjualan hanya ada di pusat untuk unit ini.
        app(PosSaleService::class)->buatTransaksi($this->koneksi, $this->koperasi, $this->unit, $this->gudang, $this->kasir, 'REK-4', [['product_id' => $this->produk, 'quantity' => 1]], [['method' => 'tunai', 'amount' => 10000]]);

        $sebelum = DB::connection($this->koneksi)->table('sales')->count();
        $hasil = app(RekonsiliasiService::class)->bandingkan($this->koneksi, $this->unit);

        $this->assertSame([
            'cocok' => 1,
            'total_berbeda' => 1,
            'belum_terkirim' => 1,
            'hilang_di_pusat' => 1,
            'hanya_di_pusat' => 1,
        ], $hasil['ringkasan']);

        $this->assertSame('REK-1', $hasil['selisih']['total_berbeda'][0]['kunci']);
        $this->assertSame('REK-2', $hasil['selisih']['belum_terkirim'][0]['kunci']);
        $this->assertSame('REK-5', $hasil['selisih']['hilang_di_pusat'][0]['kunci']);
        $this->assertSame('REK-4', $hasil['selisih']['hanya_di_pusat'][0]['kunci']);

        $this->assertSame($sebelum, DB::connection($this->koneksi)->table('sales')->count(), 'Pembandingan tidak boleh mengubah data pusat.');
    }

    public function test_koneksi_putus_di_tengah_pengiriman_lalu_pulih_tanpa_duplikat(): void
    {
        $pos = app(LocalPosService::class);
        $barang = [['product_id' => $this->produk, 'quantity' => 1]];

        $pos->jual($this->kasir->id, 'PUT-1', $barang, 100000);
        $pos->jual($this->kasir->id, 'PUT-2', $barang, 100000);
        $pos->jual($this->kasir->id, 'PUT-3', $barang, 100000);

        // Koneksi putus saat penjualan kedua dikirim; penjualan pertama dan ketiga tetap sampai.
        $real = app(PosSaleService::class);
        $pusatPutus = Mockery::mock(PosSaleService::class)->makePartial();
        $panggilan = 0;
        $pusatPutus->shouldReceive('buatTransaksi')->andReturnUsing(function (...$args) use ($real, &$panggilan) {
            $panggilan++;

            if ($panggilan === 2) {
                throw new RuntimeException('SQLSTATE[HY000] [2006] MySQL server has gone away');
            }

            return $real->buatTransaksi(...$args);
        });

        $hasilPutus = (new LocalSyncService($pusatPutus))->kirimTertunda($this->koneksi, $this->koperasi, $this->unit, $this->gudang);
        $this->assertSame(['terkirim' => 2, 'tertunda' => 1], $hasilPutus);

        $setelahPutus = app(RekonsiliasiService::class)->bandingkan($this->koneksi, $this->unit);
        $this->assertSame(2, $setelahPutus['ringkasan']['cocok']);
        $this->assertSame(1, $setelahPutus['ringkasan']['belum_terkirim']);
        $this->assertStringContainsString('gone away', (string) $setelahPutus['selisih']['belum_terkirim'][0]['alasan']);

        // Koneksi pulih: sinkronisasi diulang dan hanya penjualan yang tertunda yang dikirim.
        $hasilPulih = app(LocalSyncService::class)->kirimTertunda($this->koneksi, $this->koperasi, $this->unit, $this->gudang);
        $this->assertSame(['terkirim' => 1, 'tertunda' => 0], $hasilPulih);
        $this->assertSame(3, DB::connection($this->koneksi)->table('sales')->count());

        $akhir = app(RekonsiliasiService::class)->bandingkan($this->koneksi, $this->unit);
        $this->assertSame(['cocok' => 3, 'total_berbeda' => 0, 'belum_terkirim' => 0, 'hilang_di_pusat' => 0, 'hanya_di_pusat' => 0], $akhir['ringkasan']);
    }
}
