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
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji pembayaran non-tunai saat offline: transfer dan QRIS dicatat lunas pas, wajib menyebut penyedia,
 * dan dikirim ke pusat sebagai pembayaran dengan metode dan penyedia yang sama.
 */
class PembayaranNonTunaiTest extends TestCase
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
            'allocated_quantity' => 10,
            'ceiling_quantity' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 10, 'masuk', 'Stok awal');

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

    public function test_transfer_dicatat_lunas_pas_tanpa_uang_tunai(): void
    {
        $id = app(LocalPosService::class)->jual($this->kasir->id, 'NT-1', [['product_id' => $this->produk, 'quantity' => 2]], 0, 0.0, null, null, 'transfer', 'BCA');

        $baris = DB::connection('kopdes_local')->table('local_sales')->where('id', $id)->first();
        $this->assertSame('transfer', $baris->metode_bayar);
        $this->assertSame('BCA', $baris->penyedia_bayar);
        $this->assertSame(22200.0, (float) $baris->total);
        $this->assertSame(22200.0, (float) $baris->paid);
        $this->assertSame(0.0, (float) $baris->change_amount);
    }

    public function test_qris_tanpa_penyedia_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Penyedia pembayaran');

        app(LocalPosService::class)->jual($this->kasir->id, 'NT-2', [['product_id' => $this->produk, 'quantity' => 1]], 0, 0.0, null, null, 'qris', '  ');
    }

    public function test_metode_tidak_dikenal_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Metode pembayaran tidak dikenal');

        app(LocalPosService::class)->jual($this->kasir->id, 'NT-3', [['product_id' => $this->produk, 'quantity' => 1]], 0, 0.0, null, null, 'kartu', 'BRI');
    }

    public function test_transfer_terkirim_ke_pusat_dengan_metode_dan_penyedia_yang_sama(): void
    {
        app(LocalPosService::class)->jual($this->kasir->id, 'NT-4', [['product_id' => $this->produk, 'quantity' => 2]], 0, 0.0, null, null, 'transfer', 'BCA');

        $hasil = app(LocalSyncService::class)->kirimTertunda($this->koneksi, $this->koperasi, $this->unit, $this->gudang);

        $this->assertSame(['terkirim' => 1, 'tertunda' => 0], $hasil);

        $pembayaran = DB::connection($this->koneksi)->table('payments')->first(['method', 'provider', 'amount']);
        $this->assertSame('transfer', $pembayaran->method);
        $this->assertSame('BCA', $pembayaran->provider);
        $this->assertSame(22200.0, (float) $pembayaran->amount);
    }

    public function test_tunai_tetap_berjalan_dengan_kembalian(): void
    {
        $id = app(LocalPosService::class)->jual($this->kasir->id, 'NT-5', [['product_id' => $this->produk, 'quantity' => 2]], 25000);

        $baris = DB::connection('kopdes_local')->table('local_sales')->where('id', $id)->first();
        $this->assertSame('tunai', $baris->metode_bayar);
        $this->assertNull($baris->penyedia_bayar);
        $this->assertSame(2800.0, (float) $baris->change_amount);
    }
}
