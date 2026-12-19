<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AnggotaService;
use App\Services\JurnalService;
use App\Services\RegionalCooperativeService;
use App\Services\SimpananService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar tutup buku: hanya tahun yang sudah berakhir yang ditawarkan dan bisa ditutup, konfirmasi wajib,
 * SHU jasa anggota tampil per anggota, dan akun tanpa izin keuangan.tutup_buku ditolak.
 */
class TutupBukuWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private User $induk;

    private User $kasir;

    private User $indukLain;

    protected function setUp(): void
    {
        parent::setUp();

        // Transaksi dicatat pada pertengahan 2026.
        Carbon::setTestNow('2026-06-15 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $kop = app(RegionalCooperativeService::class);
        $this->koperasi = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');

        $id = $this->akunUji('Induk Uji');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Induk Lain');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $this->indukLain = User::on('kopdes_national')->find($id);

        $anggota = app(AnggotaService::class)->daftarkan($this->kasir, $this->koneksi, $this->koperasi, $unit, 'Siti Aminah');
        app(SimpananService::class)->catat($this->kasir, $this->koneksi, $this->koperasi, $anggota, 'simpanan_pokok', 'setoran', 100000);

        app(JurnalService::class)->catat($this->koneksi, $this->koperasi, 'Penjualan uji', 'UJI:1', [
            ['akun' => '1-1000', 'debit' => 1000000],
            ['akun' => '4-1000', 'kredit' => 1000000],
        ]);

        // Layar dibuka setelah tahun 2026 berakhir.
        Carbon::setTestNow('2027-01-10 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_menu_tutup_buku_hanya_untuk_koperasi_induk(): void
    {
        $this->actingAs($this->induk)->get('/dashboard')->assertSee(route('tutup-buku.pilih'));
        $this->actingAs($this->kasir)->get('/dashboard')->assertDontSee(route('tutup-buku.pilih'));
        $this->actingAs($this->induk)->get(route('tutup-buku.pilih'))->assertRedirect(route('tutup-buku.daftar', self::UJI_INDUK));
    }

    public function test_tahun_yang_sudah_berakhir_ditawarkan_dengan_laba_sementara(): void
    {
        $this->actingAs($this->induk)->get(route('tutup-buku.daftar', self::UJI_INDUK))
            ->assertOk()
            ->assertSee('value="2026"', false)
            ->assertDontSee('value="2027"', false)
            ->assertSee('1.000.000,00');
    }

    public function test_tahun_berjalan_tidak_ditawarkan_sebelum_berakhir(): void
    {
        Carbon::setTestNow('2026-12-20 09:00:00');

        $this->actingAs($this->induk)->get(route('tutup-buku.daftar', self::UJI_INDUK))
            ->assertOk()
            ->assertSee('baru bisa ditutup setelah 31 Desember 2026')
            ->assertDontSee('value="2026"', false);

        $this->actingAs($this->induk)->post(route('tutup-buku.tutup', self::UJI_INDUK), ['tahun' => 2026, 'konfirmasi' => '1'])
            ->assertSessionHasErrors('tutup');

        $this->assertSame(0, DB::connection($this->koneksi)->table('fiscal_periods')->count());
    }

    public function test_tutup_buku_tanpa_konfirmasi_ditolak(): void
    {
        $this->actingAs($this->induk)->post(route('tutup-buku.tutup', self::UJI_INDUK), ['tahun' => 2026])
            ->assertSessionHasErrors('konfirmasi');

        $this->assertSame(0, DB::connection($this->koneksi)->table('fiscal_periods')->count());
    }

    public function test_tutup_buku_membagi_shu_dan_rinciannya_tampil(): void
    {
        $this->actingAs($this->induk)->post(route('tutup-buku.tutup', self::UJI_INDUK), ['tahun' => 2026, 'konfirmasi' => '1'])
            ->assertRedirect(route('tutup-buku.tampil', [self::UJI_INDUK, 2026]));

        $periode = DB::connection($this->koneksi)->table('fiscal_periods')->where('year', 2026)->first();
        $this->assertSame(1000000.0, (float) $periode->laba_bersih);

        // Jasa anggota 40 persen dari SHU 1.000.000, seluruhnya untuk satu-satunya anggota bersaldo.
        $this->actingAs($this->induk)->get(route('tutup-buku.tampil', [self::UJI_INDUK, 2026]))
            ->assertOk()
            ->assertSee('Siti Aminah')
            ->assertSee('400.000,00');

        $this->actingAs($this->induk)->get(route('tutup-buku.daftar', self::UJI_INDUK))
            ->assertSee('Induk Uji')
            ->assertDontSee('value="2026"', false);
    }

    public function test_tahun_yang_sudah_ditutup_tidak_bisa_ditutup_lagi(): void
    {
        $this->actingAs($this->induk)->post(route('tutup-buku.tutup', self::UJI_INDUK), ['tahun' => 2026, 'konfirmasi' => '1']);

        $this->actingAs($this->induk)->post(route('tutup-buku.tutup', self::UJI_INDUK), ['tahun' => 2026, 'konfirmasi' => '1'])
            ->assertSessionHasErrors('tutup');

        $this->assertSame(1, DB::connection($this->koneksi)->table('fiscal_periods')->count());
    }

    public function test_akun_tanpa_izin_tutup_buku_ditolak(): void
    {
        $this->actingAs($this->kasir)->get(route('tutup-buku.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->indukLain)->get(route('tutup-buku.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->indukLain)->post(route('tutup-buku.tutup', self::UJI_INDUK), ['tahun' => 2026, 'konfirmasi' => '1'])->assertForbidden();

        $this->assertSame(0, DB::connection($this->koneksi)->table('fiscal_periods')->count());
    }

    public function test_rincian_tahun_yang_belum_ditutup_tidak_ada(): void
    {
        $this->actingAs($this->induk)->get(route('tutup-buku.tampil', [self::UJI_INDUK, 2025]))->assertNotFound();
    }
}
