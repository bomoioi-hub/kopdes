<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MenuService;
use App\Services\RegionalCooperativeService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji menu per peran dan akses halaman laporan.
 *
 * Menu hanya memudahkan navigasi. Yang diuji di sini adalah bahwa setiap halaman laporan
 * tetap menolak akun yang tidak berwenang, walaupun URL-nya diketik langsung.
 */
class MenuDanLaporanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $this->koperasi = app(RegionalCooperativeService::class)
            ->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function akun(string $nama, string $peran, string $scopeType, ?string $scopeCode = null, string $status = 'aktif'): User
    {
        $id = $this->akunUji($nama, $status);

        if ($peran !== '') {
            $this->beriPeranUji($id, $peran, $scopeType, $scopeCode);
        }

        return User::on('kopdes_national')->find($id);
    }

    public function test_admin_nasional_hanya_melihat_menu_laporan_nasional(): void
    {
        $admin = $this->akun('Nasional Uji', 'admin_nasional', 'national');

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('laporan.nasional'))
            ->assertDontSee(route('laporan.keuangan'))
            ->assertDontSee(route('laporan.regional'));
    }

    public function test_beranda_tidak_menyebut_akun_tanpa_menu_jika_menu_ada(): void
    {
        $admin = $this->akun('Nasional Uji', 'admin_nasional', 'national');

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Menu yang tampil sesuai izin akun Anda')
            ->assertDontSee('belum memiliki menu');
    }

    public function test_admin_nasional_dapat_membuka_laporan_nasional(): void
    {
        $admin = $this->akun('Nasional Uji', 'admin_nasional', 'national');

        $this->actingAs($admin)->get('/laporan/nasional')
            ->assertOk()
            ->assertSee('Laporan Nasional')
            ->assertSee('Tersedia');
    }

    public function test_admin_unit_tidak_mendapat_menu_laporan_dan_ditolak_dari_laporan(): void
    {
        $unit = $this->akun('Unit Uji', 'admin_unit', 'organization', self::UJI_UNIT);

        $this->actingAs($unit)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('lokal.kasir'))
            ->assertDontSee('belum memiliki menu')
            ->assertDontSee(route('laporan.nasional'))
            ->assertDontSee(route('laporan.keuangan'));

        $this->actingAs($unit)->get('/laporan/nasional')->assertForbidden();
        $this->actingAs($unit)->get('/laporan/keuangan/'.self::UJI_INDUK)->assertForbidden();
    }

    public function test_admin_kopdes_induk_melihat_neraca_dan_laba_rugi_koperasinya(): void
    {
        $induk = $this->akun('Induk Uji', 'admin_kopdes_induk', 'organization', self::UJI_INDUK);

        $this->actingAs($induk)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('laporan.keuangan'));

        $this->actingAs($induk)->get('/laporan/keuangan/'.self::UJI_INDUK)
            ->assertOk()
            ->assertSee('Neraca seimbang')
            ->assertSee('Laba bersih');
    }

    public function test_induk_lain_tidak_bisa_melihat_keuangan_koperasi_ini(): void
    {
        $induk = $this->akun('Induk Uji', 'admin_kopdes_induk', 'organization', self::UJI_INDUK);

        $this->actingAs($induk)->get('/laporan/keuangan/'.self::UJI_INDUK_LAIN)->assertForbidden();
    }

    public function test_admin_regional_hanya_melihat_provinsi_dalam_cakupannya(): void
    {
        $regional = $this->akun('Regional Sumut Uji', 'admin_regional', 'regional', '12');

        $this->actingAs($regional)->get('/laporan/regional')
            ->assertOk()
            ->assertSee(route('laporan.regional.tampil', '12'));

        $this->actingAs($regional)->get('/laporan/regional/12')
            ->assertOk()
            ->assertSee('Kopdes Uji');

        $this->actingAs($regional)->get('/laporan/regional/14')->assertForbidden();
    }

    public function test_akun_nonaktif_tidak_mendapat_menu_meski_punya_peran(): void
    {
        $nonaktif = $this->akun('Nasional Nonaktif', 'admin_nasional', 'national', null, 'nonaktif');

        $this->actingAs($nonaktif)->get('/dashboard')
            ->assertOk()
            ->assertDontSee(route('laporan.nasional'));
    }

    public function test_kepala_halaman_menampilkan_jejak_tingkat_organisasi_pengguna(): void
    {
        $unit = $this->akun('Unit Uji', 'admin_unit', 'organization', self::UJI_UNIT);

        $this->actingAs($unit)->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Sumatera Utara', 'Organisasi '.self::UJI_INDUK, 'Organisasi '.self::UJI_UNIT]);

        $regional = $this->akun('Regional Sumut Uji', 'admin_regional', 'regional', '12');

        $this->actingAs($regional)->get('/dashboard')->assertOk()->assertSee('Sumatera Utara');
    }

    public function test_menu_dikelompokkan_menurut_alur_kerja_tanpa_kehilangan_butir(): void
    {
        $menu = [
            ['label' => 'Laporan Keuangan', 'url' => '/a'],
            ['label' => 'Kasir Unit', 'url' => '/b'],
            ['label' => 'Anggota & Simpanan', 'url' => '/c'],
            ['label' => 'Produk & Harga', 'url' => '/d'],
            ['label' => 'Menu Baru', 'url' => '/e'],
        ];

        $kelompok = MenuService::kelompokkan($menu);

        $this->assertSame(['Laporan', 'Toko', 'Barang', 'Koperasi', 'Lainnya'], array_column($kelompok, 'judul'));
        $this->assertSame(5, array_sum(array_map(fn ($k) => count($k['butir']), $kelompok)));
        $this->assertSame('shopping-basket', $kelompok[1]['butir'][0]['ikon']);
    }
}
