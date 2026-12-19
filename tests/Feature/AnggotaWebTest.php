<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AnggotaService;
use App\Services\RegionalCooperativeService;
use App\Services\SimpananService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar keanggotaan dan simpanan: hanya admin unit yang bisa membuka dan mencatat,
 * aturan simpanan tetap berlaku lewat layar, dan anggota unit lain tidak bisa dibuka.
 */
class AnggotaWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $unitLain;

    private User $kasir;

    private User $kasirLain;

    private User $induk;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $kop = app(RegionalCooperativeService::class);
        $this->koperasi = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $koperasiLain = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');
        $this->unitLain = $kop->tambahUnit($this->koneksi, $koperasiLain, self::UJI_UNIT_LAIN, self::UJI_DESA, 'Unit Lain');

        $id = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Kasir Lain');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT_LAIN);
        $this->kasirLain = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Induk Uji');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function anggotaUji(string $nama = 'Siti Aminah'): string
    {
        return app(AnggotaService::class)->daftarkan($this->kasir, $this->koneksi, $this->koperasi, $this->unit, $nama);
    }

    public function test_menu_anggota_tampil_untuk_admin_unit_dan_langsung_membuka_unitnya(): void
    {
        $this->actingAs($this->kasir)->get('/dashboard')->assertSee(route('anggota.pilih'));
        $this->actingAs($this->kasir)->get(route('anggota.pilih'))->assertRedirect(route('anggota.daftar', self::UJI_UNIT));
        $this->actingAs($this->induk)->get('/dashboard')->assertDontSee(route('anggota.pilih'));
    }

    public function test_admin_unit_melihat_daftar_anggota_dan_saldonya(): void
    {
        $anggota = $this->anggotaUji();
        app(SimpananService::class)->catat($this->kasir, $this->koneksi, $this->koperasi, $anggota, 'simpanan_pokok', 'setoran', 100000);

        $this->actingAs($this->kasir)->get(route('anggota.daftar', self::UJI_UNIT))
            ->assertOk()
            ->assertSee('Siti Aminah')
            ->assertSee('000001')
            ->assertSee('100.000,00');
    }

    public function test_mendaftarkan_anggota_baru_lewat_layar(): void
    {
        $respons = $this->actingAs($this->kasir)->post(route('anggota.simpan', self::UJI_UNIT), [
            'nama' => 'Budi Santoso',
            'telepon' => '081234567890',
        ]);

        $anggota = DB::connection($this->koneksi)->table('members')->where('name', 'Budi Santoso')->first();

        $this->assertNotNull($anggota);
        $this->assertSame($this->unit, $anggota->cooperative_unit_id);
        $respons->assertRedirect(route('anggota.tampil', [self::UJI_UNIT, $anggota->id]));
    }

    public function test_setoran_tercatat_dan_tampil_di_halaman_anggota(): void
    {
        $anggota = $this->anggotaUji();

        $this->actingAs($this->kasir)->post(route('anggota.simpanan', [self::UJI_UNIT, $anggota]), [
            'jenis' => 'simpanan_wajib',
            'arah' => 'setoran',
            'jumlah' => 25000,
        ])->assertRedirect(route('anggota.tampil', [self::UJI_UNIT, $anggota]));

        $this->assertSame(25000.0, app(SimpananService::class)->saldo($this->koneksi, $anggota, 'simpanan_wajib'));

        $this->actingAs($this->kasir)->get(route('anggota.tampil', [self::UJI_UNIT, $anggota]))
            ->assertOk()
            ->assertSee('25.000,00');
    }

    public function test_penarikan_simpanan_pokok_ditolak_dengan_pesan(): void
    {
        $anggota = $this->anggotaUji();
        app(SimpananService::class)->catat($this->kasir, $this->koneksi, $this->koperasi, $anggota, 'simpanan_pokok', 'setoran', 100000);

        $this->actingAs($this->kasir)
            ->from(route('anggota.tampil', [self::UJI_UNIT, $anggota]))
            ->post(route('anggota.simpanan', [self::UJI_UNIT, $anggota]), ['jenis' => 'simpanan_pokok', 'arah' => 'penarikan', 'jumlah' => 10000])
            ->assertSessionHasErrors('simpanan');

        $this->assertSame(100000.0, app(SimpananService::class)->saldo($this->koneksi, $anggota, 'simpanan_pokok'));
    }

    public function test_penarikan_melebihi_saldo_ditolak(): void
    {
        $anggota = $this->anggotaUji();
        app(SimpananService::class)->catat($this->kasir, $this->koneksi, $this->koperasi, $anggota, 'simpanan_sukarela', 'setoran', 5000);

        $this->actingAs($this->kasir)
            ->post(route('anggota.simpanan', [self::UJI_UNIT, $anggota]), ['jenis' => 'simpanan_sukarela', 'arah' => 'penarikan', 'jumlah' => 6000])
            ->assertSessionHasErrors('simpanan');

        $this->assertSame(5000.0, app(SimpananService::class)->saldo($this->koneksi, $anggota, 'simpanan_sukarela'));
    }

    public function test_menonaktifkan_anggota(): void
    {
        $anggota = $this->anggotaUji();

        $this->actingAs($this->kasir)->post(route('anggota.nonaktifkan', [self::UJI_UNIT, $anggota]))
            ->assertRedirect(route('anggota.tampil', [self::UJI_UNIT, $anggota]));

        $this->assertSame('nonaktif', DB::connection($this->koneksi)->table('members')->where('id', $anggota)->value('status'));
    }

    public function test_akun_tanpa_izin_anggota_ditolak(): void
    {
        $this->actingAs($this->induk)->get(route('anggota.daftar', self::UJI_UNIT))->assertForbidden();
        $this->actingAs($this->kasirLain)->get(route('anggota.daftar', self::UJI_UNIT))->assertForbidden();
        $this->actingAs($this->kasirLain)->post(route('anggota.simpan', self::UJI_UNIT), ['nama' => 'Penyusup'])->assertForbidden();

        $this->assertFalse(DB::connection($this->koneksi)->table('members')->where('name', 'Penyusup')->exists());
    }

    public function test_anggota_unit_lain_tidak_bisa_dibuka_lewat_alamat_unit_sendiri(): void
    {
        $anggotaLain = app(AnggotaService::class)->daftarkan($this->kasirLain, $this->koneksi, DB::connection($this->koneksi)->table('cooperatives')->where('organization_id', self::UJI_INDUK_LAIN)->value('id'), $this->unitLain, 'Anggota Lain');

        $this->actingAs($this->kasir)->get(route('anggota.tampil', [self::UJI_UNIT, $anggotaLain]))->assertNotFound();
        $this->actingAs($this->kasir)->post(route('anggota.simpanan', [self::UJI_UNIT, $anggotaLain]), ['jenis' => 'simpanan_wajib', 'arah' => 'setoran', 'jumlah' => 1000])->assertNotFound();
    }

    public function test_alamat_dengan_id_koperasi_induk_tidak_dianggap_unit(): void
    {
        $this->actingAs($this->kasir)->get(route('anggota.daftar', self::UJI_INDUK))->assertNotFound();
    }
}
