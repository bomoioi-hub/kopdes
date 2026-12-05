<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LocalPosService;
use App\Services\LocalSnapshotService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\TransferPaketService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji ekspor paket transfer dari unit dan impornya ke database regional:
 * checksum, pencegahan impor ganda, dan penolakan paket milik unit lain.
 */
class TransferPaketTest extends TestCase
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

        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
        app(LocalPosService::class)->jual($this->kasir->id, 'PAKET-1', [['product_id' => $this->produk, 'quantity' => 2]], 20000);
        app(LocalPosService::class)->jual($this->kasir->id, 'PAKET-2', [['product_id' => $this->produk, 'quantity' => 3]], 30000);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_paket_diekspor_lalu_diimpor_dengan_tanda_terima(): void
    {
        $paket = app(TransferPaketService::class)->ekspor($this->koperasi, $this->unit);

        $tanda = app(TransferPaketService::class)->impor($this->koneksi, $this->koperasi, $this->unit, $paket);

        $this->assertSame(2, $tanda['jumlah_penjualan']);
        $this->assertSame('tertahan', $tanda['status']);
        $this->assertSame(2, DB::connection($this->koneksi)->table('import_package_sales')->count());
        $this->assertSame(1, DB::connection($this->koneksi)->table('import_packages')->count());
    }

    public function test_paket_yang_sama_tidak_bisa_diimpor_dua_kali(): void
    {
        $paket = app(TransferPaketService::class)->ekspor($this->koperasi, $this->unit);
        app(TransferPaketService::class)->impor($this->koneksi, $this->koperasi, $this->unit, $paket);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('sudah pernah diimpor');

        app(TransferPaketService::class)->impor($this->koneksi, $this->koperasi, $this->unit, $paket);
    }

    public function test_paket_yang_diubah_ditolak_karena_checksum_tidak_cocok(): void
    {
        $paket = app(TransferPaketService::class)->ekspor($this->koperasi, $this->unit);
        $diubah = str_replace('"quantity":2.0', '"quantity":20.0', $paket);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Checksum tidak cocok');

        app(TransferPaketService::class)->impor($this->koneksi, $this->koperasi, $this->unit, $diubah);
    }

    public function test_paket_unit_lain_ditolak(): void
    {
        $paket = app(TransferPaketService::class)->ekspor($this->koperasi, $this->unit);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bukan milik unit');

        app(TransferPaketService::class)->impor($this->koneksi, $this->koperasi, self::UJI_UNIT_LAIN, $paket);
    }

    public function test_isi_bukan_json_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(TransferPaketService::class)->impor($this->koneksi, $this->koperasi, $this->unit, 'ini bukan json');
    }
}
