<?php

namespace Tests\Feature;

use App\Services\ImporWilayahService;
use App\Services\RegionalDatabaseManager;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji perintah dan halaman yang dibutuhkan untuk pemasangan di hosting: admin nasional pertama, pendaftaran
 * database regional, impor wilayah, seeder yang aman untuk produksi, dan halaman galat.
 */
class SiapHostingTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $berkasCsv;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->siapkanDataWilayahDanRegional();

        $this->berkasCsv = sys_get_temp_dir().'/wilayah-uji-'.uniqid().'.csv';
    }

    protected function tearDown(): void
    {
        File::delete($this->berkasCsv);
        parent::tearDown();
    }

    public function test_pasang_admin_membuat_admin_nasional_pertama_hanya_sekali(): void
    {
        $this->artisan('kopdes:pasang-admin', ['email' => 'admin.pertama@uji.test', 'nama' => 'Admin Pertama'])
            ->expectsQuestion('Kata sandi', 'Kopi-Hangat-2026')
            ->expectsQuestion('Ulangi kata sandi', 'Kopi-Hangat-2026')
            ->assertExitCode(0);

        $akun = DB::connection('kopdes_national')->table('users')->where('email', 'admin.pertama@uji.test')->first();
        $this->assertNotNull($akun);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Kopi-Hangat-2026', $akun->password));

        $peran = DB::connection('kopdes_national')->table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $akun->id)->first(['r.name', 'ur.scope_type']);
        $this->assertSame('admin_nasional', $peran->name);
        $this->assertSame('national', $peran->scope_type);

        $this->artisan('kopdes:pasang-admin', ['email' => 'kedua@uji.test', 'nama' => 'Admin Kedua'])
            ->assertExitCode(1);
        $this->assertFalse(DB::connection('kopdes_national')->table('users')->where('email', 'kedua@uji.test')->exists());
    }

    public function test_pasang_admin_menolak_sandi_yang_tidak_memenuhi_kebijakan(): void
    {
        $this->artisan('kopdes:pasang-admin', ['email' => 'admin.lemah@uji.test', 'nama' => 'Admin Lemah'])
            ->expectsQuestion('Kata sandi', 'pendek1')
            ->expectsQuestion('Ulangi kata sandi', 'pendek1')
            ->assertExitCode(1);

        $this->assertFalse(DB::connection('kopdes_national')->table('users')->where('email', 'admin.lemah@uji.test')->exists());
    }

    public function test_daftar_regional_berhasil_dan_koneksinya_bisa_dibuka(): void
    {
        DB::connection('kopdes_national')->table('provinces')->insert(['code' => '14', 'name' => 'Riau', 'created_at' => now(), 'updated_at' => now()]);

        $sumut = app(RegionalDatabaseManager::class)->connectionFor('12');
        $cfg = config("database.connections.{$sumut}");

        $this->artisan('kopdes:daftar-regional', [
            'provinsi' => '14',
            'nama' => 'Regional Riau',
            '--database' => $cfg['database'],
            '--user' => $cfg['username'],
            '--host' => $cfg['host'],
            '--port' => $cfg['port'],
        ])->expectsQuestion('Kata sandi database regional', (string) $cfg['password'])
            ->assertExitCode(0);

        $baris = DB::connection('kopdes_national')->table('regional_databases')->where('province_code', '14')->first();
        $this->assertSame('kopdes_regional_14', $baris->connection_name);

        $kredensial = DB::connection('kopdes_national')->table('regional_database_credentials')->where('regional_database_id', $baris->id)->value('encrypted_credentials');
        $isi = json_decode(Crypt::decryptString($kredensial), true);
        $this->assertSame('mysql', $isi['driver']);
        $this->assertSame($cfg['database'], $isi['database']);

        $this->assertSame('kopdes_regional_14', app(RegionalDatabaseManager::class)->connectionFor('14'));
    }

    public function test_daftar_regional_dibatalkan_jika_koneksi_gagal_tanpa_sisa_di_registri(): void
    {
        DB::connection('kopdes_national')->table('provinces')->insert(['code' => '15', 'name' => 'Jambi', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('kopdes:daftar-regional', [
            'provinsi' => '15',
            'nama' => 'Regional Jambi',
            '--host' => '127.0.0.1',
            '--port' => '1',
            '--database' => 'tidak_ada',
            '--user' => 'tidak_ada',
        ])->expectsQuestion('Kata sandi database regional', 'salah')
            ->assertExitCode(1);

        $this->assertFalse(DB::connection('kopdes_national')->table('regional_databases')->where('province_code', '15')->exists());
    }

    public function test_daftar_regional_menolak_provinsi_dan_nama_koneksi_tidak_valid(): void
    {
        $this->artisan('kopdes:daftar-regional', ['provinsi' => '99', 'nama' => 'Tidak Ada'])->assertExitCode(1);
        $this->artisan('kopdes:daftar-regional', ['provinsi' => '12', 'nama' => 'Nama Salah', '--koneksi' => 'Kopdes-Salah'])->assertExitCode(1);
    }

    public function test_impor_wilayah_membangun_hirarki_dan_bisa_diulang_tanpa_duplikat(): void
    {
        file_put_contents($this->berkasCsv, implode("\n", [
            'kode;nama',
            '13;Provinsi Baru',
            '13.01;Kabupaten Baru',
            '13.01.01;Kecamatan Baru',
            '13.01.01.0001;Desa Baru',
            '99.01;Induk Tidak Ada',
        ]));

        $impor = app(ImporWilayahService::class);
        $pertama = $impor->impor($this->berkasCsv);
        $this->assertSame(['diimpor' => 4, 'dilewati' => 1], $pertama);

        $kedua = $impor->impor($this->berkasCsv);
        $this->assertSame(4, $kedua['diimpor']);
        $this->assertSame(1, DB::connection('kopdes_national')->table('villages')->where('code', '1301010001')->count());
        $this->assertSame('Desa Baru', DB::connection('kopdes_national')->table('villages')->where('code', '1301010001')->value('name'));
        $this->assertSame(1, DB::connection('kopdes_national')->table('regencies')->where('code', '1301')->count());
    }

    public function test_seeder_utama_tidak_membuat_akun_uji(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertFalse(DB::connection('kopdes_national')->table('users')->where('email', 'test@example.com')->exists());
    }

    public function test_halaman_galat_menampilkan_pesan_ramah(): void
    {
        $this->get('/halaman-yang-tidak-ada-sama-sekali')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertDontSee('Stack trace');
    }
}
