<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
use App\Services\LocalPosService;
use App\Services\LocalSnapshotService;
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
 * Menguji perintah ekspor dan impor paket di perangkat: kata sandi diminta di terminal, bundel kunci
 * dibaca dari berkas lokal, dan penolakan bila kata sandi salah.
 */
class PaketCommandTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private const SANDI = 'sandi-uji-123';

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $produk;

    private User $kasir;

    private int $induk;

    /** @var array{sign_public: string, sign_secret: string, box_public: string, box_secret: string} */
    private array $kunciKasir;

    /** @var array{sign_public: string, sign_secret: string, box_public: string, box_secret: string} */
    private array $kunciInduk;

    /** @var list<string> */
    private array $berkasSementara = [];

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
        $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);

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

        $this->induk = $this->akunUji('Manajer Induk');
        $this->beriPeranUji($this->induk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);

        $kripto = app(KriptografiPaketService::class);
        $this->kunciKasir = $kripto->buatKunci();
        $this->kunciInduk = $kripto->buatKunci();

        app(KunciManajerService::class)->daftarkan($idKasir, $this->kunciKasir['sign_public'], $this->kunciKasir['box_public']);
        app(KunciManajerService::class)->daftarkan($this->induk, $this->kunciInduk['sign_public'], $this->kunciInduk['box_public']);

        app(LocalSnapshotService::class)->segarkan($this->koneksi, $this->koperasi, $this->unit);
        app(LocalPosService::class)->jual($this->kasir->id, 'PAKET-1', [['product_id' => $this->produk, 'quantity' => 2]], 22200);
        app(LocalPosService::class)->jual($this->kasir->id, 'PAKET-2', [['product_id' => $this->produk, 'quantity' => 3]], 33300);
    }

    protected function tearDown(): void
    {
        foreach ($this->berkasSementara as $berkas) {
            @unlink($berkas);
        }

        Carbon::setTestNow();
        parent::tearDown();
    }

    private function berkas(string $isi): string
    {
        $path = sys_get_temp_dir().'/kopdes-uji-'.uniqid().'.txt';
        file_put_contents($path, $isi);
        $this->berkasSementara[] = $path;

        return $path;
    }

    private function bundel(array $kunci): string
    {
        return $this->berkas(app(KriptografiPaketService::class)->bungkusKunci($kunci, self::SANDI));
    }

    public function test_ekspor_membuat_paket_dengan_kata_sandi_dari_terminal(): void
    {
        $keluaran = $this->berkas('');
        unlink($keluaran);
        $this->berkasSementara[] = $keluaran;

        $this->artisan('kopdes:paket-ekspor', [
            '--koperasi' => $this->koperasi,
            '--unit' => $this->unit,
            '--pengirim' => $this->kasir->id,
            '--penerima' => $this->induk,
            '--bundel' => $this->bundel($this->kunciKasir),
            '--keluaran' => $keluaran,
        ])->expectsQuestion('Kata sandi bundel kunci pengirim', self::SANDI)
            ->assertExitCode(0);

        $this->assertFileExists($keluaran);
        $this->assertStringNotContainsString('Beras', file_get_contents($keluaran));

        $tandaTerima = preg_replace('/\.[^.\/]+$/', '', $keluaran).'.tanda-terima.html';
        $this->berkasSementara[] = $tandaTerima;

        $this->assertFileExists($tandaTerima);
        $html = file_get_contents($tandaTerima);
        $this->assertStringContainsString('Rp 55.500', $html);
        $this->assertStringContainsString(hash('sha256', file_get_contents($keluaran)), $html);
        $this->assertStringContainsString('Kasir Uji', $html);
    }

    public function test_ekspor_ditolak_jika_kata_sandi_salah(): void
    {
        $keluaran = sys_get_temp_dir().'/kopdes-uji-gagal-'.uniqid().'.txt';
        $this->berkasSementara[] = $keluaran;

        $this->artisan('kopdes:paket-ekspor', [
            '--koperasi' => $this->koperasi,
            '--unit' => $this->unit,
            '--pengirim' => $this->kasir->id,
            '--penerima' => $this->induk,
            '--bundel' => $this->bundel($this->kunciKasir),
            '--keluaran' => $keluaran,
        ])->expectsQuestion('Kata sandi bundel kunci pengirim', 'salah-salah-salah')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist($keluaran);
    }

    private function paketTerenkripsi(): string
    {
        return app(\App\Services\TransferPaketService::class)->ekspor(
            $this->koperasi,
            $this->unit,
            $this->kasir->id,
            $this->kunciKasir['sign_secret'],
            $this->kunciInduk['box_public']
        );
    }

    public function test_impor_tanpa_opsi_terapkan_menahan_paket(): void
    {
        $this->artisan('kopdes:paket-impor', [
            '--organisasi' => self::UJI_UNIT,
            '--bundel' => $this->bundel($this->kunciInduk),
            '--berkas' => $this->berkas($this->paketTerenkripsi()),
        ])->expectsQuestion('Kata sandi bundel kunci penerima', self::SANDI)
            ->assertExitCode(0);

        $this->assertSame('tertahan', DB::connection($this->koneksi)->table('import_packages')->value('status'));
    }

    public function test_impor_dengan_opsi_terapkan_menerapkan_paket(): void
    {
        $gudang = DB::connection($this->koneksi)->table('warehouses')->where('cooperative_unit_id', $this->unit)->value('id');
        app(\App\Services\StockService::class)->catat($this->koneksi, $this->koperasi, $gudang, $this->produk, 10, 'masuk', 'Stok awal');

        $this->artisan('kopdes:paket-impor', [
            '--organisasi' => self::UJI_UNIT,
            '--bundel' => $this->bundel($this->kunciInduk),
            '--berkas' => $this->berkas($this->paketTerenkripsi()),
            '--terapkan' => true,
        ])->expectsQuestion('Kata sandi bundel kunci penerima', self::SANDI)
            ->assertExitCode(0);

        $this->assertSame('diterapkan', DB::connection($this->koneksi)->table('import_packages')->value('status'));
    }

    public function test_impor_ditolak_jika_kata_sandi_penerima_salah(): void
    {
        $this->artisan('kopdes:paket-impor', [
            '--organisasi' => self::UJI_UNIT,
            '--bundel' => $this->bundel($this->kunciInduk),
            '--berkas' => $this->berkas($this->paketTerenkripsi()),
        ])->expectsQuestion('Kata sandi bundel kunci penerima', 'salah-salah-salah')
            ->assertExitCode(1);

        $this->assertSame(0, DB::connection($this->koneksi)->table('import_packages')->count());
    }
}
