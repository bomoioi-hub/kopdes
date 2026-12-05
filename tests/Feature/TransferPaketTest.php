<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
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
 * Menguji paket transfer terenkripsi: ekspor, verifikasi tanda tangan, pembukaan dengan kunci penerima,
 * pencegahan impor ganda, penolakan paket dari pengirim tanpa kunci, dan penolakan paket yang diubah.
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

    /** @var array{sign_public: string, sign_secret: string, box_public: string, box_secret: string} */
    private array $kunciKasir;

    /** @var array{sign_public: string, sign_secret: string, box_public: string, box_secret: string} */
    private array $kunciInduk;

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

        $kripto = app(KriptografiPaketService::class);
        $this->kunciKasir = $kripto->buatKunci();
        $this->kunciInduk = $kripto->buatKunci();

        app(KunciManajerService::class)->daftarkan($idKasir, $this->kunciKasir['sign_public'], $this->kunciKasir['box_public']);

        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
        app(LocalPosService::class)->jual($this->kasir->id, 'PAKET-1', [['product_id' => $this->produk, 'quantity' => 2]], 20000);
        app(LocalPosService::class)->jual($this->kasir->id, 'PAKET-2', [['product_id' => $this->produk, 'quantity' => 3]], 30000);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ekspor(): string
    {
        return app(TransferPaketService::class)->ekspor(
            $this->koperasi,
            $this->unit,
            $this->kasir->id,
            $this->kunciKasir['sign_secret'],
            $this->kunciInduk['box_public']
        );
    }

    private function impor(string $paket, ?array $kunciPenerima = null, ?string $unit = null): array
    {
        return app(TransferPaketService::class)->impor(
            $this->koneksi,
            $this->koperasi,
            $unit ?? $this->unit,
            $paket,
            $kunciPenerima ?? $this->kunciInduk
        );
    }

    public function test_paket_terenkripsi_diimpor_dengan_tanda_terima(): void
    {
        $tanda = $this->impor($this->ekspor());

        $this->assertSame(2, $tanda['jumlah_penjualan']);
        $this->assertSame($this->kasir->id, $tanda['pengirim_user_id']);
        $this->assertSame('tertahan', $tanda['status']);
        $this->assertSame(2, DB::connection($this->koneksi)->table('import_package_sales')->count());
    }

    public function test_isi_paket_tidak_terbaca_sebagai_teks_biasa(): void
    {
        $paket = $this->ekspor();

        $this->assertStringNotContainsString('Beras', $paket);
        $this->assertStringNotContainsString('PAKET-1', $paket);
    }

    public function test_paket_yang_sama_tidak_bisa_diimpor_dua_kali(): void
    {
        $paket = $this->ekspor();
        $this->impor($paket);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('sudah pernah diimpor');

        $this->impor($paket);
    }

    public function test_paket_yang_diubah_ditolak_karena_tanda_tangan_tidak_cocok(): void
    {
        $amplop = json_decode($this->ekspor(), true);
        $amplop['ciphertext'] = base64_encode('isi palsu');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Tanda tangan');

        $this->impor(json_encode($amplop));
    }

    public function test_id_paket_yang_diganti_ditolak(): void
    {
        $amplop = json_decode($this->ekspor(), true);
        $amplop['id'] = '00000000-0000-4000-8000-000000000000';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Tanda tangan');

        $this->impor(json_encode($amplop));
    }

    public function test_paket_tidak_bisa_dibuka_dengan_kunci_penerima_lain(): void
    {
        $kunciLain = app(KriptografiPaketService::class)->buatKunci();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tidak dapat dibuka');

        $this->impor($this->ekspor(), $kunciLain);
    }

    public function test_pengirim_tanpa_kunci_terdaftar_ditolak(): void
    {
        $amplop = json_decode($this->ekspor(), true);
        DB::connection('kopdes_national')->table('manager_public_keys')->delete();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('belum memiliki kunci');

        $this->impor(json_encode($amplop));
    }

    public function test_paket_unit_lain_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bukan milik unit');

        $this->impor($this->ekspor(), null, self::UJI_UNIT_LAIN);
    }

    public function test_pengirim_yang_kehilangan_izin_ditolak(): void
    {
        $paket = $this->ekspor();
        DB::connection('kopdes_national')->table('user_roles')->where('user_id', $this->kasir->id)->delete();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('izin penjualan');

        $this->impor($paket);
    }

    public function test_paket_dari_kunci_yang_sudah_dicabut_ditolak(): void
    {
        $paket = $this->ekspor();

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        app(KunciManajerService::class)->cabut(User::on('kopdes_national')->find($idInduk), $this->kasir->id, self::UJI_UNIT);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('kuncinya sudah dicabut');

        $this->impor($paket);
    }

    public function test_format_bukan_versi_dua_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->impor(json_encode(['versi' => 1, 'id' => 'x']));
    }
}
