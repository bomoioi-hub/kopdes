<?php

namespace Tests\Feature;

use App\Services\ApiTokenService;
use App\Services\KunciManajerService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji API baca untuk aplikasi terhubung: token wajib, token dicabut atau kedaluwarsa ditolak, akun nonaktif
 * ditolak, dan izin per organisasi tetap dihormati.
 */
class ApiBacaTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $token;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudang;

    private string $produk;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $this->koperasi = app(RegionalCooperativeService::class)
            ->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = app(RegionalCooperativeService::class)
            ->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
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

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudang, $this->produk, 7, 'masuk', 'Stok awal');

        $pengurus = $this->akunUji('Pengurus Pusat');
        $this->beriPeranUji($pengurus, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);

        $this->token = app(ApiTokenService::class)->terbitkan($pengurus, 'Aplikasi Uji');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dengan(string $token): array
    {
        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    public function test_permintaan_tanpa_token_ditolak(): void
    {
        $this->getJson('/api/v1/organisasi')->assertUnauthorized();
    }

    public function test_token_palsu_ditolak(): void
    {
        $this->getJson('/api/v1/organisasi', $this->dengan('kpd_tidak_dikenal'))->assertUnauthorized();
    }

    public function test_token_sah_membuka_daftar_organisasi_yang_boleh_dilihat(): void
    {
        $this->getJson('/api/v1/organisasi', $this->dengan($this->token))
            ->assertOk()
            ->assertJsonFragment(['id' => self::UJI_INDUK])
            ->assertJsonFragment(['id' => self::UJI_UNIT])
            ->assertJsonMissing(['id' => self::UJI_UNIT_LAIN]);
    }

    public function test_stok_unit_dibaca_dengan_saldo_yang_benar(): void
    {
        $this->getJson('/api/v1/organisasi/'.self::UJI_UNIT.'/stok', $this->dengan($this->token))
            ->assertOk()
            ->assertJsonPath('data.produk.0.nama', 'Beras')
            ->assertJsonPath('data.produk.0.saldo', 7)
            ->assertJsonPath('data.produk.0.jatah', 10);
    }

    public function test_stok_organisasi_di_luar_cakupan_ditolak_dengan_403(): void
    {
        $this->getJson('/api/v1/organisasi/'.self::UJI_UNIT_LAIN.'/stok', $this->dengan($this->token))
            ->assertForbidden();
    }

    public function test_stok_untuk_induk_ditolak_dengan_422(): void
    {
        $this->getJson('/api/v1/organisasi/'.self::UJI_INDUK.'/stok', $this->dengan($this->token))
            ->assertStatus(422);
    }

    public function test_token_yang_sudah_dicabut_ditolak(): void
    {
        $pengurus = DB::connection('kopdes_national')->table('api_tokens')->value('user_id');
        app(ApiTokenService::class)->cabutSemua($pengurus);

        $this->getJson('/api/v1/organisasi', $this->dengan($this->token))->assertUnauthorized();
    }

    public function test_token_yang_sudah_kedaluwarsa_ditolak(): void
    {
        Carbon::setTestNow('2027-01-10 09:00:00');

        $this->getJson('/api/v1/organisasi', $this->dengan($this->token))->assertUnauthorized();
    }

    public function test_token_akun_nonaktif_ditolak(): void
    {
        DB::connection('kopdes_national')->table('users')
            ->where('email', 'pengurus.pusat@uji.test')->update(['status' => 'nonaktif']);

        $this->getJson('/api/v1/organisasi', $this->dengan($this->token))->assertUnauthorized();
    }

    public function test_token_disimpan_hanya_dalam_bentuk_hash(): void
    {
        $tersimpan = DB::connection('kopdes_national')->table('api_tokens')->value('token_hash');

        $this->assertNotSame($this->token, $tersimpan);
        $this->assertSame(hash('sha256', $this->token), $tersimpan);
    }
}
