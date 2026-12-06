<?php

namespace Tests\Feature;

use App\Services\ApiTokenService;
use App\Services\CadanganService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji cadangan dengan mariadb-dump sungguhan terhadap database uji: cadangan utuh, deteksi berkas yang
 * berubah atau hilang, pembersihan cadangan kedaluwarsa, dan pencatatan pelaku pada perintah token.
 */
class CadanganTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->siapkanDataWilayahDanRegional();

        $this->folder = sys_get_temp_dir().'/kopdes-cadangan-'.uniqid();
        File::makeDirectory($this->folder, 0700, true);
        config(['kopdes.cadangan.folder' => $this->folder]);

        // Di server, database lokal selalu berupa berkas SQLite. Di tes, koneksinya dialihkan ke berkas sementara.
        $lokal = $this->folder.'/lokal-uji.sqlite';
        touch($lokal);
        config(['database.connections.kopdes_local.database' => $lokal]);
        DB::purge('kopdes_local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        DB::purge('kopdes_local');
        parent::tearDown();
    }

    public function test_cadangan_berisi_dump_nasional_dan_terverifikasi(): void
    {
        $hasil = app(CadanganService::class)->buat($this->folder);

        $namaBerkas = array_column($hasil['berkas'], 'nama');
        $this->assertContains('kopdes_national.sql.gz', $namaBerkas);
        $this->assertGreaterThanOrEqual(2, count($hasil['berkas']));
        $this->assertSame([], app(CadanganService::class)->verifikasi($hasil['folder']));

        $gz = gzopen($hasil['folder'].'/kopdes_national.sql.gz', 'rb');
        $isi = '';
        while (! gzeof($gz)) {
            $isi .= gzread($gz, 65536);
        }
        gzclose($gz);

        $this->assertStringContainsString('CREATE TABLE', $isi);
    }

    public function test_berkas_yang_berubah_terdeteksi(): void
    {
        $hasil = app(CadanganService::class)->buat($this->folder);
        file_put_contents($hasil['folder'].'/kopdes_national.sql.gz', 'rusak', FILE_APPEND);

        $masalah = app(CadanganService::class)->verifikasi($hasil['folder']);

        $this->assertNotEmpty($masalah);
        $this->assertStringContainsString('kopdes_national.sql.gz tidak cocok', implode(' ', $masalah));
    }

    public function test_berkas_yang_hilang_terdeteksi(): void
    {
        $hasil = app(CadanganService::class)->buat($this->folder);
        unlink($hasil['folder'].'/kopdes_national.sql.gz');

        $this->assertStringContainsString('hilang', implode(' ', app(CadanganService::class)->verifikasi($hasil['folder'])));
    }

    public function test_folder_tanpa_manifest_tidak_dianggap_cadangan(): void
    {
        File::makeDirectory($this->folder.'/acak', 0700, true);

        $this->assertStringContainsString('Manifest tidak ditemukan', app(CadanganService::class)->verifikasi($this->folder.'/acak')[0]);
    }

    public function test_pembersihan_hanya_menghapus_cadangan_yang_kedaluwarsa(): void
    {
        $sekarang = Carbon::parse('2026-12-06 09:00:00');
        $tua = $this->folder.'/20261120-010000';
        $baru = $this->folder.'/20261205-010000';
        $lain = $this->folder.'/catatan-biasa';

        foreach ([$tua => '2026-11-16 01:00:00', $baru => '2026-12-05 01:00:00'] as $folder => $waktu) {
            File::makeDirectory($folder, 0700, true);
            File::put($folder.'/manifest.json', json_encode(['dibuat_pada' => Carbon::parse($waktu)->toIso8601String(), 'berkas' => []]));
        }
        File::makeDirectory($lain, 0700, true);

        $dihapus = app(CadanganService::class)->bersihkan($this->folder, 14, $sekarang);

        $this->assertSame(['20261120-010000'], $dihapus);
        $this->assertDirectoryDoesNotExist($tua);
        $this->assertDirectoryExists($baru);
        $this->assertDirectoryExists($lain, 'Folder tanpa manifest tidak boleh disentuh.');
    }

    public function test_perintah_cadangan_lalu_verifikasi_berjalan(): void
    {
        $this->artisan('kopdes:cadangan')->assertExitCode(0);

        $folder = collect(File::directories($this->folder))->first();
        $this->assertNotNull($folder);

        $this->artisan('kopdes:verifikasi-cadangan', ['folder' => $folder])->assertExitCode(0);
    }

    public function test_pelaku_token_dicatat_di_jejak_audit(): void
    {
        $admin = DB::connection('kopdes_national')->table('users')->insertGetId([
            'name' => 'Admin Token', 'email' => 'admin.token@uji.test', 'password' => Hash::make('rahasia-uji-2026'),
            'status' => 'aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $pengguna = DB::connection('kopdes_national')->table('users')->insertGetId([
            'name' => 'Pengguna Token', 'email' => 'pengguna.token@uji.test', 'password' => Hash::make('rahasia-uji-2026'),
            'status' => 'aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('kopdes:token-api', ['aksi' => 'terbitkan', 'user' => $pengguna, '--nama' => 'Aplikasi uji', '--oleh' => $admin])
            ->assertExitCode(0);
        $this->artisan('kopdes:token-api', ['aksi' => 'cabut', 'user' => $pengguna, '--oleh' => $admin])
            ->assertExitCode(0);

        $catatan = DB::connection('kopdes_national')->table('audit_log')->whereIn('aksi', ['token_api.terbitkan', 'token_api.cabut'])->get();
        $this->assertCount(2, $catatan);
        $this->assertTrue($catatan->every(fn ($c) => (int) $c->pelaku_user_id === $admin));
    }
}
