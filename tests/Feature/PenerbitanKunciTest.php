<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KunciManajerService;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji penerbitan kunci manajer oleh koperasi induk: siapa yang berwenang, dan bahwa kunci privat
 * tidak pernah tersimpan di database nasional.
 */
class PenerbitanKunciTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private User $induk;

    private int $kasirId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->siapkanDataWilayahDanRegional();

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);

        $this->kasirId = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($this->kasirId, 'admin_unit', 'organization', self::UJI_UNIT);
    }

    public function test_admin_induk_menerbitkan_kunci_untuk_manajer_unit_di_bawahnya(): void
    {
        $kunci = app(KunciManajerService::class)->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);

        $this->assertArrayHasKey('sign_secret', $kunci);
        $this->assertArrayHasKey('box_secret', $kunci);

        $tersimpan = app(KunciManajerService::class)->ambil($this->kasirId);
        $this->assertSame($kunci['sign_public'], $tersimpan['sign_public']);
        $this->assertSame($kunci['box_public'], $tersimpan['box_public']);
    }

    public function test_kunci_privat_tidak_tersimpan_di_database(): void
    {
        $kunci = app(KunciManajerService::class)->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);

        $baris = (array) DB::connection('kopdes_national')->table('manager_public_keys')->where('user_id', $this->kasirId)->first();

        $this->assertNotContains($kunci['sign_secret'], $baris);
        $this->assertNotContains($kunci['box_secret'], $baris);
    }

    public function test_manajer_unit_tidak_bisa_menerbitkan_kunci(): void
    {
        $idLain = $this->akunUji('Kasir Lain');
        $this->beriPeranUji($idLain, 'admin_unit', 'organization', self::UJI_UNIT);
        $manajerUnit = User::on('kopdes_national')->find($this->kasirId);

        $this->expectException(AuthorizationException::class);

        app(KunciManajerService::class)->terbitkan($manajerUnit, $idLain, self::UJI_UNIT);
    }

    public function test_admin_induk_koperasi_lain_tidak_bisa_menerbitkan_kunci(): void
    {
        $idIndukLain = $this->akunUji('Induk Lain');
        $this->beriPeranUji($idIndukLain, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $indukLain = User::on('kopdes_national')->find($idIndukLain);

        $this->expectException(AuthorizationException::class);

        app(KunciManajerService::class)->terbitkan($indukLain, $this->kasirId, self::UJI_UNIT);
    }

    public function test_kunci_dibungkus_untuk_perangkat_dan_bisa_dibuka_dengan_sandi_yang_benar(): void
    {
        $kripto = app(\App\Services\KriptografiPaketService::class);
        $kunci = $kripto->buatKunci();

        $bundel = $kripto->bungkusKunci($kunci, 'sandi-perangkat-1');

        $this->assertSame($kunci, $kripto->bukaKunci($bundel, 'sandi-perangkat-1'));
        $this->assertStringNotContainsString($kunci['sign_secret'], $bundel);
        $this->assertStringNotContainsString($kunci['box_secret'], base64_decode($bundel));
    }

    public function test_bundel_tidak_bisa_dibuka_dengan_sandi_salah(): void
    {
        $kripto = app(\App\Services\KriptografiPaketService::class);
        $bundel = $kripto->bungkusKunci($kripto->buatKunci(), 'sandi-perangkat-1');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kata sandi salah');

        $kripto->bukaKunci($bundel, 'sandi-yang-salah');
    }

    public function test_sandi_terlalu_pendek_ditolak(): void
    {
        $kripto = app(\App\Services\KriptografiPaketService::class);

        $this->expectException(InvalidArgumentException::class);

        $kripto->bungkusKunci($kripto->buatKunci(), 'pendek');
    }

    public function test_admin_induk_mencabut_kunci_manajer(): void
    {
        $service = app(KunciManajerService::class);
        $service->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);

        $service->cabut($this->induk, $this->kasirId, self::UJI_UNIT);

        $this->assertNull($service->ambil($this->kasirId));
    }

    public function test_manajer_unit_tidak_bisa_mencabut_kunci(): void
    {
        $service = app(KunciManajerService::class);
        $service->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);
        $manajerUnit = User::on('kopdes_national')->find($this->kasirId);

        $this->expectException(AuthorizationException::class);

        $service->cabut($manajerUnit, $this->kasirId, self::UJI_UNIT);
    }

    public function test_mencabut_akun_tanpa_kunci_aktif_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(KunciManajerService::class)->cabut($this->induk, $this->kasirId, self::UJI_UNIT);
    }

    public function test_penggantian_manajer_mencabut_kunci_lama_dan_menerbitkan_untuk_pengganti(): void
    {
        $service = app(KunciManajerService::class);
        $service->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);

        $penggantiId = $this->akunUji('Pengganti Uji');
        $this->beriPeranUji($penggantiId, 'admin_unit', 'organization', self::UJI_UNIT);

        $kunciBaru = $service->gantiManajer($this->induk, self::UJI_UNIT, $this->kasirId, $penggantiId);

        $this->assertNull($service->ambil($this->kasirId));
        $this->assertSame($kunciBaru['sign_public'], $service->ambil($penggantiId)['sign_public']);
        $this->assertSame(1, DB::connection('kopdes_national')->table('manajer_serah_terima')->count());
    }

    public function test_pengganti_tidak_menerima_kunci_jika_manajer_lama_tidak_punya_kunci_aktif(): void
    {
        $penggantiId = $this->akunUji('Pengganti Uji');
        $this->beriPeranUji($penggantiId, 'admin_unit', 'organization', self::UJI_UNIT);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tidak memiliki kunci aktif');

        app(KunciManajerService::class)->gantiManajer($this->induk, self::UJI_UNIT, $this->kasirId, $penggantiId);
    }

    public function test_kunci_lama_tetap_aktif_jika_pengganti_belum_punya_peran(): void
    {
        $service = app(KunciManajerService::class);
        $service->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);

        $penggantiId = $this->akunUji('Pengganti Tanpa Peran');

        try {
            $service->gantiManajer($this->induk, self::UJI_UNIT, $this->kasirId, $penggantiId);
            $this->fail('Penggantian seharusnya gagal.');
        } catch (InvalidArgumentException) {
        }

        $this->assertNotNull($service->ambil($this->kasirId));
        $this->assertSame(0, DB::connection('kopdes_national')->table('manajer_serah_terima')->count());
    }

    public function test_pengganti_yang_sudah_punya_kunci_ditolak(): void
    {
        $service = app(KunciManajerService::class);
        $service->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);

        $penggantiId = $this->akunUji('Pengganti Uji');
        $this->beriPeranUji($penggantiId, 'admin_unit', 'organization', self::UJI_UNIT);
        $service->terbitkan($this->induk, $penggantiId, self::UJI_UNIT);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('sudah memiliki kunci aktif');

        $service->gantiManajer($this->induk, self::UJI_UNIT, $this->kasirId, $penggantiId);
    }

    public function test_manajer_unit_tidak_bisa_melakukan_penggantian(): void
    {
        $service = app(KunciManajerService::class);
        $service->terbitkan($this->induk, $this->kasirId, self::UJI_UNIT);

        $penggantiId = $this->akunUji('Pengganti Uji');
        $manajerUnit = User::on('kopdes_national')->find($this->kasirId);

        $this->expectException(AuthorizationException::class);

        $service->gantiManajer($manajerUnit, self::UJI_UNIT, $this->kasirId, $penggantiId);
    }

    public function test_akun_tanpa_peran_di_organisasi_tidak_bisa_diterbitkan_kuncinya(): void
    {
        $tanpaPeran = $this->akunUji('Tanpa Peran');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('belum memiliki peran');

        app(KunciManajerService::class)->terbitkan($this->induk, $tanpaPeran, self::UJI_UNIT);
    }
}
