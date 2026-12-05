<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AnggotaService;
use App\Services\RegionalCooperativeService;
use App\Services\SimpananService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji pendaftaran anggota, buku besar simpanan, dan batas akses koperasi induk.
 */
class KeanggotaanSimpananTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private User $petugas;

    private User $induk;

    private User $indukLain;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $koperasi = app(RegionalCooperativeService::class);
        $this->koperasi = $koperasi->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = $koperasi->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $idPetugas = $this->akunUji('Petugas Uji');
        $this->beriPeranUji($idPetugas, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->petugas = User::on('kopdes_national')->find($idPetugas);

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);

        $idLain = $this->akunUji('Induk Lain Uji');
        $this->beriPeranUji($idLain, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $this->indukLain = User::on('kopdes_national')->find($idLain);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function daftar(string $nama = 'Siti Aminah'): string
    {
        return app(AnggotaService::class)->daftarkan($this->petugas, $this->koneksi, $this->koperasi, $this->unit, $nama, '0812-0000-0001', 'Dusun 1');
    }

    private function setor(string $anggota, string $jenis, float $jumlah): void
    {
        app(SimpananService::class)->catat($this->petugas, $this->koneksi, $this->koperasi, $anggota, $jenis, 'setoran', $jumlah);
    }

    private function tarik(string $anggota, string $jenis, float $jumlah): void
    {
        app(SimpananService::class)->catat($this->petugas, $this->koneksi, $this->koperasi, $anggota, $jenis, 'penarikan', $jumlah);
    }

    public function test_pendaftaran_anggota_mendapat_nomor_berurutan(): void
    {
        $pertama = $this->daftar('Siti Aminah');
        $kedua = $this->daftar('Budi Santoso');

        $nomor = DB::connection($this->koneksi)->table('members')->orderBy('member_number')->pluck('member_number')->all();

        $this->assertSame(['000001', '000002'], $nomor);
        $this->assertNotSame($pertama, $kedua);
    }

    public function test_koperasi_induk_tidak_bisa_mendaftarkan_anggota(): void
    {
        $this->expectException(AuthorizationException::class);

        app(AnggotaService::class)->daftarkan($this->induk, $this->koneksi, $this->koperasi, $this->unit, 'Coba Daftar');
    }

    public function test_setoran_dan_penarikan_membentuk_saldo_per_jenis(): void
    {
        $anggota = $this->daftar();

        $this->setor($anggota, 'simpanan_pokok', 100000);
        $this->setor($anggota, 'simpanan_sukarela', 50000);
        $this->tarik($anggota, 'simpanan_sukarela', 20000);

        $simpanan = app(SimpananService::class);
        $this->assertSame(30000.0, $simpanan->saldo($this->koneksi, $anggota, 'simpanan_sukarela'));
        $this->assertSame(100000.0, $simpanan->saldo($this->koneksi, $anggota, 'simpanan_pokok'));
        $this->assertSame(130000.0, $simpanan->saldo($this->koneksi, $anggota));
    }

    public function test_penarikan_melebihi_saldo_ditolak_dan_saldo_tidak_berubah(): void
    {
        $anggota = $this->daftar();
        $this->setor($anggota, 'simpanan_sukarela', 10000);

        try {
            $this->tarik($anggota, 'simpanan_sukarela', 10001);
            $this->fail('Seharusnya ditolak karena saldo tidak cukup.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(10000.0, app(SimpananService::class)->saldo($this->koneksi, $anggota, 'simpanan_sukarela'));
        }
    }

    public function test_simpanan_pokok_tidak_bisa_ditarik(): void
    {
        $anggota = $this->daftar();
        $this->setor($anggota, 'simpanan_pokok', 100000);

        $this->expectException(InvalidArgumentException::class);

        $this->tarik($anggota, 'simpanan_pokok', 1000);
    }

    public function test_anggota_nonaktif_tidak_bisa_menerima_transaksi(): void
    {
        $anggota = $this->daftar();
        app(AnggotaService::class)->nonaktifkan($this->petugas, $this->koneksi, $this->koperasi, $anggota);

        $this->expectException(InvalidArgumentException::class);

        $this->setor($anggota, 'simpanan_wajib', 25000);
    }

    public function test_induk_bisa_melihat_ringkasan_koperasi_sendiri(): void
    {
        $anggota = $this->daftar();
        $this->setor($anggota, 'simpanan_pokok', 100000);
        $this->setor($anggota, 'simpanan_wajib', 25000);

        $ringkasan = app(SimpananService::class)->ringkasan($this->induk, $this->koneksi, $this->koperasi);

        $this->assertSame(1, $ringkasan['anggota_aktif']);
        $this->assertSame(125000.0, $ringkasan['total']);
        $this->assertSame(25000.0, $ringkasan['per_jenis']['simpanan_wajib']);
    }

    public function test_induk_dari_koperasi_lain_dan_kasir_tidak_bisa_melihat_ringkasan(): void
    {
        $this->expectException(AuthorizationException::class);

        app(SimpananService::class)->ringkasan($this->indukLain, $this->koneksi, $this->koperasi);
    }

    public function test_kasir_tidak_bisa_melihat_ringkasan_koperasi(): void
    {
        $this->expectException(AuthorizationException::class);

        app(SimpananService::class)->ringkasan($this->petugas, $this->koneksi, $this->koperasi);
    }

    public function test_koperasi_induk_tidak_bisa_mencatat_simpanan(): void
    {
        $anggota = $this->daftar();

        $this->expectException(AuthorizationException::class);

        app(SimpananService::class)->catat($this->induk, $this->koneksi, $this->koperasi, $anggota, 'simpanan_wajib', 'setoran', 5000);
    }
}
