<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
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
 * Menguji jadwal rotasi kunci, penerbitan ulang setelah pencabutan, dan bukti penyerahan fisik.
 */
class KunciJadwalTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private User $induk;

    private User $tanpaIzin;

    private int $manajer;

    private KunciManajerService $kunci;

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

        $idLain = $this->akunUji('Tanpa Izin');
        $this->beriPeranUji($idLain, 'admin_unit', 'organization', self::UJI_UNIT_LAIN);
        $this->tanpaIzin = User::on('kopdes_national')->find($idLain);

        $this->manajer = $this->akunUji('Manajer Unit');
        $this->beriPeranUji($this->manajer, 'admin_unit', 'organization', self::UJI_UNIT);

        $this->kunci = app(KunciManajerService::class);
        $kripto = app(KriptografiPaketService::class)->buatKunci();
        $this->kunci->daftarkan($this->manajer, $kripto['sign_public'], $kripto['box_public']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_status_jadwal_berubah_sesuai_tanggal(): void
    {
        $this->assertSame('aman', $this->kunci->daftarKunciAktif(self::UJI_UNIT, Carbon::parse('2027-10-01'))[0]['status']);
        $this->assertSame('akan_jatuh_tempo', $this->kunci->daftarKunciAktif(self::UJI_UNIT, Carbon::parse('2027-11-30'))[0]['status']);
        $this->assertSame('jatuh_tempo', $this->kunci->daftarKunciAktif(self::UJI_UNIT, Carbon::parse('2027-12-06'))[0]['status']);
    }

    public function test_tanggal_jatuh_tempo_mengikuti_masa_berlaku_konfigurasi(): void
    {
        $daftar = $this->kunci->daftarKunciAktif(self::UJI_UNIT, Carbon::parse('2026-12-05'));

        $this->assertSame('2027-12-05', $daftar[0]['jatuh_tempo']);
        $this->assertSame(365, $daftar[0]['hari_tersisa']);
    }

    public function test_penerbitan_ulang_setelah_pencabutan_menghasilkan_kunci_aktif(): void
    {
        $this->kunci->cabut($this->induk, $this->manajer, self::UJI_UNIT);
        $this->assertNull($this->kunci->ambil($this->manajer));

        $baru = app(KriptografiPaketService::class)->buatKunci();
        $this->kunci->daftarkan($this->manajer, $baru['sign_public'], $baru['box_public']);

        $this->assertSame($baru['box_public'], $this->kunci->ambil($this->manajer)['box_public']);
    }

    public function test_penyerahan_terbit_tercatat_sebagai_bukti(): void
    {
        $this->kunci->catatPenyerahan($this->induk, $this->manajer, self::UJI_UNIT, 'terbit', 'BA-001/2026', '2026-12-05', 'Perangkat diserahkan langsung');

        $bukti = $this->kunci->daftarBukti(self::UJI_UNIT);

        $this->assertCount(1, $bukti);
        $this->assertSame('terbit', $bukti[0]->jenis);
        $this->assertSame('BA-001/2026', $bukti[0]->nomor_berita);
        $this->assertSame('Manajer Unit', $bukti[0]->nama);
    }

    public function test_penyerahan_ditolak_jika_akun_belum_punya_kunci_aktif(): void
    {
        $this->kunci->cabut($this->induk, $this->manajer, self::UJI_UNIT);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('kunci aktif');

        $this->kunci->catatPenyerahan($this->induk, $this->manajer, self::UJI_UNIT, 'terbit', 'BA-002/2026', '2026-12-05');
    }

    public function test_bukti_tanpa_nomor_berita_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->kunci->catatPenyerahan($this->induk, $this->manajer, self::UJI_UNIT, 'terbit', '   ', '2026-12-05');
    }

    public function test_bukti_dari_akun_tanpa_izin_ditolak(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->kunci->catatPenyerahan($this->tanpaIzin, $this->manajer, self::UJI_UNIT, 'terbit', 'BA-003/2026', '2026-12-05');
    }

    public function test_web_mencatat_bukti_dan_menolak_akun_tanpa_izin(): void
    {
        $this->actingAs($this->induk)
            ->post(route('kunci.bukti', self::UJI_UNIT), [
                'user_id' => $this->manajer,
                'jenis' => 'terbit',
                'nomor_berita' => 'BA-004/2026',
                'tanggal' => '2026-12-05',
            ])
            ->assertRedirect(route('kunci.daftar', self::UJI_UNIT));

        $this->assertCount(1, $this->kunci->daftarBukti(self::UJI_UNIT));

        $this->actingAs($this->tanpaIzin)
            ->post(route('kunci.bukti', self::UJI_UNIT), [
                'user_id' => $this->manajer,
                'jenis' => 'terbit',
                'nomor_berita' => 'BA-005/2026',
                'tanggal' => '2026-12-05',
            ])
            ->assertForbidden();
    }

    public function test_perintah_menampilkan_kunci_yang_mendekati_jatuh_tempo(): void
    {
        $this->artisan('kopdes:kunci-jatuh-tempo', ['--tanggal' => '2027-11-30'])
            ->expectsOutputToContain('akan_jatuh_tempo')
            ->assertExitCode(0);
    }

    public function test_perintah_tidak_menampilkan_apa_pun_jika_semua_masih_aman(): void
    {
        $this->artisan('kopdes:kunci-jatuh-tempo', ['--tanggal' => '2026-12-06'])
            ->expectsOutputToContain('Tidak ada kunci')
            ->assertExitCode(0);
    }
}
