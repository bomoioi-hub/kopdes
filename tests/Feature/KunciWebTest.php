<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar pencabutan kunci manajer: hanya akun ber-izin peran.tetapkan yang bisa melihat dan mencabut,
 * dan kunci yang dicabut tidak lagi muncul sebagai aktif.
 */
class KunciWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private User $induk;

    private User $unitUser;

    private int $manajerUnit;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->siapkanDataWilayahDanRegional();

        $idInduk = $this->akunUji('Admin Induk');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);

        $idUnit = $this->akunUji('Kasir Unit');
        $this->beriPeranUji($idUnit, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->unitUser = User::on('kopdes_national')->find($idUnit);

        $this->manajerUnit = $this->akunUji('Manajer Unit');
        $this->beriPeranUji($this->manajerUnit, 'admin_unit', 'organization', self::UJI_UNIT);
        $kunci = app(KriptografiPaketService::class)->buatKunci();
        app(KunciManajerService::class)->daftarkan($this->manajerUnit, $kunci['sign_public'], $kunci['box_public']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_induk_melihat_daftar_kunci_aktif_di_organisasinya(): void
    {
        $this->actingAs($this->induk)->get(route('kunci.daftar', self::UJI_UNIT))
            ->assertOk()
            ->assertSee('Manajer Unit');
    }

    public function test_akun_tanpa_izin_tidak_bisa_melihat_daftar_kunci(): void
    {
        $this->actingAs($this->unitUser)->get(route('kunci.daftar', self::UJI_UNIT))->assertForbidden();
    }

    public function test_induk_mencabut_kunci_dan_kunci_tidak_lagi_aktif(): void
    {
        $this->actingAs($this->induk)
            ->post(route('kunci.cabut', self::UJI_UNIT), ['user_id' => $this->manajerUnit])
            ->assertRedirect(route('kunci.daftar', self::UJI_UNIT));

        $this->assertNotNull(DB::connection('kopdes_national')->table('manager_public_keys')
            ->where('user_id', $this->manajerUnit)->value('revoked_at'));
    }

    public function test_akun_tanpa_izin_tidak_bisa_mencabut_kunci(): void
    {
        $this->actingAs($this->unitUser)
            ->post(route('kunci.cabut', self::UJI_UNIT), ['user_id' => $this->manajerUnit])
            ->assertForbidden();

        $this->assertNull(DB::connection('kopdes_national')->table('manager_public_keys')
            ->where('user_id', $this->manajerUnit)->value('revoked_at'));
    }

    public function test_pencabutan_akun_tanpa_kunci_aktif_menampilkan_galat(): void
    {
        $this->actingAs($this->induk)
            ->post(route('kunci.cabut', self::UJI_UNIT), ['user_id' => $this->manajerUnit])
            ->assertRedirect();

        $this->actingAs($this->induk)
            ->post(route('kunci.cabut', self::UJI_UNIT), ['user_id' => $this->manajerUnit])
            ->assertSessionHasErrors('cabut');
    }
}
