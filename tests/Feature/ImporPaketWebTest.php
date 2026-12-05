<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegionalCooperativeService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji daftar paket impor dan tanda terima cetak: isi tanda terima sesuai data paket, dan paket hanya terbuka
 * untuk akun yang memiliki izin unit.lihat pada organisasi unit tersebut.
 */
class ImporPaketWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private const PAKET = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private User $induk;

    private User $tanpaIzin;

    private string $koperasi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $koneksi = $this->siapkanDataWilayahDanRegional();

        $this->koperasi = app(RegionalCooperativeService::class)
            ->tambahKoperasi($koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $unit = app(RegionalCooperativeService::class)
            ->tambahUnit($koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $idKasir = $this->akunUji('Kasir Uji');
        $idInduk = $this->akunUji('Admin Induk');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);

        $idLain = $this->akunUji('Tanpa Izin');
        $this->beriPeranUji($idLain, 'admin_unit', 'organization', self::UJI_UNIT_LAIN);
        $this->tanpaIzin = User::on('kopdes_national')->find($idLain);

        DB::connection($koneksi)->table('import_packages')->insert([
            'id' => self::PAKET,
            'cooperative_id' => $this->koperasi,
            'cooperative_unit_id' => $unit,
            'pengirim_user_id' => $idKasir,
            'checksum' => str_repeat('a', 64),
            'jumlah_penjualan' => 1,
            'status' => 'tertahan',
            'diterima_at' => '2026-12-05 09:00:00',
        ]);

        DB::connection($koneksi)->table('import_package_sales')->insert([
            'package_id' => self::PAKET,
            'idempotency_key' => 'KUNCI-1',
            'payload' => json_encode(['created_at' => '2026-12-03 10:00:00', 'total' => 20000, 'paid' => 25000, 'change_amount' => 5000]),
            'status' => 'tertahan',
        ]);

        $this->koneksi = $koneksi;
    }

    private string $koneksi;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_daftar_paket_menampilkan_paket_unit(): void
    {
        $this->actingAs($this->induk)->get(route('impor.daftar', self::UJI_UNIT))
            ->assertOk()
            ->assertSee(self::PAKET)
            ->assertSee('1 penjualan');
    }

    public function test_tanda_terima_memuat_data_paket_dan_rincian_penjualan(): void
    {
        $this->actingAs($this->induk)->get(route('impor.tanda-terima', [self::UJI_UNIT, self::PAKET]))
            ->assertOk()
            ->assertSee(self::PAKET)
            ->assertSee('Kasir Uji')
            ->assertSee('Rp 20.000')
            ->assertSee('2026-12-03 10:00:00')
            ->assertSee('KUNCI-1');
    }

    public function test_akun_tanpa_izin_tidak_bisa_membuka_tanda_terima(): void
    {
        $this->actingAs($this->tanpaIzin)->get(route('impor.tanda-terima', [self::UJI_UNIT, self::PAKET]))
            ->assertForbidden();
    }

    public function test_paket_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->actingAs($this->induk)
            ->get(route('impor.tanda-terima', [self::UJI_UNIT, '99999999-9999-4999-8999-999999999999']))
            ->assertNotFound();
    }
}
