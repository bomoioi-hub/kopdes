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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji diskon penjualan: hanya manajer unit (pemegang penjualan.diskon) yang boleh memberi, alasan wajib diisi,
 * batas 50 persen berlaku baik offline maupun saat sinkronisasi, dan setiap diskon tercatat di log_diskon.
 */
class DiskonPenjualanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

    private User $manajer;

    private User $tanpaIzin;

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

        $idManajer = $this->akunUji('Manajer Unit');
        $this->beriPeranUji($idManajer, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->manajer = User::on('kopdes_national')->find($idManajer);

        $idLain = $this->akunUji('Tanpa Diskon');
        $this->beriPeranUji($idLain, 'admin_unit', 'organization', self::UJI_UNIT_LAIN);
        $this->tanpaIzin = User::on('kopdes_national')->find($idLain);

        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_manajer_memberi_diskon_offline_dan_total_berkurang(): void
    {
        // Subtotal 20.000 (2 kg). Diskon 2.000 (10 persen) dengan alasan.
        app(LocalPosService::class)->jual($this->manajer->id, 'DISK-1', [['product_id' => $this->produk, 'quantity' => 2]], 19980, 2000, 'Pelanggan setia', self::UJI_UNIT);

        $jual = DB::connection('kopdes_local')->table('local_sales')->first(['subtotal', 'discount', 'total', 'alasan_diskon', 'change_amount']);

        $this->assertSame(20000.0, (float) $jual->subtotal);
        $this->assertSame(2000.0, (float) $jual->discount);
        $this->assertSame(19980.0, (float) $jual->total);
        $this->assertSame('Pelanggan setia', $jual->alasan_diskon);
        $this->assertSame(0.0, (float) $jual->change_amount);
    }

    public function test_diskon_tanpa_alasan_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Alasan diskon');

        app(LocalPosService::class)->jual($this->manajer->id, 'DISK-2', [['product_id' => $this->produk, 'quantity' => 2]], 19980, 2000, '  ', self::UJI_UNIT);
    }

    public function test_diskon_di_atas_lima_puluh_persen_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('50');

        // 60 persen dari 20.000 = 12.000.
        app(LocalPosService::class)->jual($this->manajer->id, 'DISK-3', [['product_id' => $this->produk, 'quantity' => 2]], 8000, 12000, 'Promosi', self::UJI_UNIT);
    }

    public function test_ppn_sebelas_persen_dicatat_dan_ikut_terkirim_ke_pusat(): void
    {
        app(LocalPosService::class)->jual($this->manajer->id, 'PPN-1', [['product_id' => $this->produk, 'quantity' => 2]], 22200);

        $lokal = DB::connection('kopdes_local')->table('local_sales')->first(['tax', 'tax_persen', 'total']);
        $this->assertSame(2200.0, (float) $lokal->tax);
        $this->assertSame(11.0, (float) $lokal->tax_persen);
        $this->assertSame(22200.0, (float) $lokal->total);

        $hasil = app(LocalSyncService::class)->kirimTertunda($this->koneksi, $this->koperasi, $this->unit, $this->gudang);

        $this->assertSame(['terkirim' => 1, 'tertunda' => 0], $hasil);
        $this->assertSame(22200.0, (float) DB::connection($this->koneksi)->table('sales')->value('total'));
    }

    public function test_akun_tanpa_izin_diskon_ditolak(): void
    {
        $this->expectException(AuthorizationException::class);

        app(LocalPosService::class)->jual($this->tanpaIzin->id, 'DISK-4', [['product_id' => $this->produk, 'quantity' => 2]], 19980, 2000, 'Coba-coba', self::UJI_UNIT);
    }

    public function test_diskon_offline_masuk_ke_pusat_dan_tercatat_di_log(): void
    {
        app(LocalPosService::class)->jual($this->manajer->id, 'DISK-5', [['product_id' => $this->produk, 'quantity' => 2]], 19980, 2000, 'Pelanggan setia', self::UJI_UNIT);

        $hasil = app(LocalSyncService::class)->kirimTertunda($this->koneksi, $this->koperasi, $this->unit, $this->gudang);

        $this->assertSame(['terkirim' => 1, 'tertunda' => 0], $hasil);

        $pusat = DB::connection($this->koneksi)->table('sales')->first(['discount', 'total']);
        $this->assertSame(2000.0, (float) $pusat->discount);
        $this->assertSame(19980.0, (float) $pusat->total);

        $log = DB::connection($this->koneksi)->table('log_diskon')->first();
        $this->assertSame(2000.0, (float) $log->diskon);
        $this->assertSame(10.0, (float) $log->persen);
        $this->assertSame('Pelanggan setia', $log->alasan);
        $this->assertSame($this->manajer->id, (int) $log->kasir_user_id);
    }
}
