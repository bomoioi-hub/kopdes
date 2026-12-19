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
 * Menguji penerbitan kunci di pusat: bundel ditulis dengan kata sandi, kunci publik terdaftar, bukti penyerahan
 * tercatat, dan tidak ada yang tertinggal bila izin atau kata sandi tidak memenuhi syarat.
 */
class KunciTerbitkanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private const SANDI = 'sandi-pusat-123';

    private User $pusat;

    private User $tanpaIzin;

    private int $manajer;

    /** @var list<string> */
    private array $berkasSementara = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->siapkanDataWilayahDanRegional();

        $idPusat = $this->akunUji('Admin Induk');
        $this->beriPeranUji($idPusat, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->pusat = User::on('kopdes_national')->find($idPusat);

        $idLain = $this->akunUji('Tanpa Izin');
        $this->beriPeranUji($idLain, 'admin_unit', 'organization', self::UJI_UNIT_LAIN);
        $this->tanpaIzin = User::on('kopdes_national')->find($idLain);

        $this->manajer = $this->akunUji('Manajer Unit');
        $this->beriPeranUji($this->manajer, 'admin_unit', 'organization', self::UJI_UNIT);
    }

    protected function tearDown(): void
    {
        foreach ($this->berkasSementara as $berkas) {
            @unlink($berkas);
        }

        Carbon::setTestNow();
        parent::tearDown();
    }

    private function keluaran(): string
    {
        $path = sys_get_temp_dir().'/kopdes-kunci-uji-'.uniqid().'.bundel';
        $this->berkasSementara[] = $path;

        return $path;
    }

    public function test_penerbitan_menulis_bundel_terdaftar_dan_mencatat_bukti(): void
    {
        $keluaran = $this->keluaran();

        $this->artisan('kopdes:kunci-terbitkan', [
            '--pemberi' => $this->pusat->id,
            '--target' => $this->manajer,
            '--organisasi' => self::UJI_UNIT,
            '--berita' => 'BA-010/2026',
            '--keluaran' => $keluaran,
        ])->expectsQuestion('Kata sandi bundel kunci', self::SANDI)
            ->expectsQuestion('Ulangi kata sandi bundel kunci', self::SANDI)
            ->assertExitCode(0);

        $this->assertFileExists($keluaran);

        $kunci = app(KunciManajerService::class);
        $terdaftar = $kunci->ambil($this->manajer);
        $this->assertNotNull($terdaftar);

        $bundel = app(KriptografiPaketService::class)->bukaKunci(trim(file_get_contents($keluaran)), self::SANDI);
        $this->assertSame($terdaftar['box_public'], $bundel['box_public']);
        $this->assertSame($terdaftar['sign_public'], $bundel['sign_public']);

        $bukti = $kunci->daftarBukti(self::UJI_UNIT);
        $this->assertCount(1, $bukti);
        $this->assertSame('terbit', $bukti[0]->jenis);
        $this->assertSame('BA-010/2026', $bukti[0]->nomor_berita);
    }

    public function test_akun_tanpa_izin_tidak_menerbitkan_apa_pun(): void
    {
        $keluaran = $this->keluaran();

        $this->artisan('kopdes:kunci-terbitkan', [
            '--pemberi' => $this->tanpaIzin->id,
            '--target' => $this->manajer,
            '--organisasi' => self::UJI_UNIT,
            '--berita' => 'BA-011/2026',
            '--keluaran' => $keluaran,
        ])->assertExitCode(1);

        $this->assertFileDoesNotExist($keluaran);
        $this->assertNull(app(KunciManajerService::class)->ambil($this->manajer));
    }

    public function test_berkas_yang_sudah_ada_tidak_ditimpa(): void
    {
        $keluaran = $this->keluaran();
        file_put_contents($keluaran, 'bundel lama');

        $this->artisan('kopdes:kunci-terbitkan', [
            '--pemberi' => $this->pusat->id,
            '--target' => $this->manajer,
            '--organisasi' => self::UJI_UNIT,
            '--berita' => 'BA-012/2026',
            '--keluaran' => $keluaran,
        ])->assertExitCode(1);

        $this->assertSame('bundel lama', file_get_contents($keluaran));
        $this->assertNull(app(KunciManajerService::class)->ambil($this->manajer));
    }

    public function test_kata_sandi_yang_tidak_sama_dihentikan(): void
    {
        $keluaran = $this->keluaran();

        $this->artisan('kopdes:kunci-terbitkan', [
            '--pemberi' => $this->pusat->id,
            '--target' => $this->manajer,
            '--organisasi' => self::UJI_UNIT,
            '--berita' => 'BA-013/2026',
            '--keluaran' => $keluaran,
        ])->expectsQuestion('Kata sandi bundel kunci', self::SANDI)
            ->expectsQuestion('Ulangi kata sandi bundel kunci', 'berbeda-berbeda')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist($keluaran);
        $this->assertNull(app(KunciManajerService::class)->ambil($this->manajer));
    }

    public function test_target_tanpa_peran_membatalkan_pendaftaran_dan_menghapus_bundel(): void
    {
        $keluaran = $this->keluaran();
        $tanpaPeran = $this->akunUji('Belum Ada Peran');

        $this->artisan('kopdes:kunci-terbitkan', [
            '--pemberi' => $this->pusat->id,
            '--target' => $tanpaPeran,
            '--organisasi' => self::UJI_UNIT,
            '--berita' => 'BA-014/2026',
            '--keluaran' => $keluaran,
        ])->expectsQuestion('Kata sandi bundel kunci', self::SANDI)
            ->expectsQuestion('Ulangi kata sandi bundel kunci', self::SANDI)
            ->assertExitCode(1);

        $this->assertFileDoesNotExist($keluaran);
        $this->assertNull(app(KunciManajerService::class)->ambil($tanpaPeran));
        $this->assertSame(0, DB::connection('kopdes_national')->table('bukti_penyerahan_kunci')->count());
    }
}
