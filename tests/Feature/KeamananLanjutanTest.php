<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\KebijakanSandiService;
use App\Services\RoleAssignmentService;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji lanjutan keamanan: jejak audit untuk tindakan sensitif, pembatasan login per akun, dan kebijakan
 * kata sandi yang dipakai saat kata sandi diatur dari terminal.
 */
class KeamananLanjutanTest extends TestCase
{
    use MenyiapkanDatabaseNasional;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
    }

    private function akunUji(string $nama, string $email): int
    {
        return DB::connection('kopdes_national')->table('users')->insertGetId([
            'name' => $nama,
            'email' => $email,
            'password' => Hash::make('rahasia-uji-2026'),
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_pemberian_peran_tercatat_di_jejak_audit(): void
    {
        $adminId = $this->akunUji('Admin Nasional', 'admin.nasional@uji.test');
        DB::connection('kopdes_national')->table('user_roles')->insert(['user_id' => $adminId, 'role_id' => DB::connection('kopdes_national')->table('roles')->where('name', 'admin_nasional')->value('id'), 'scope_type' => 'national', 'scope_code' => null, 'created_at' => now(), 'updated_at' => now()]);
        $targetId = $this->akunUji('Target Regional', 'target.regional@uji.test');

        app(RoleAssignmentService::class)->assign(
            User::on('kopdes_national')->find($adminId),
            User::on('kopdes_national')->find($targetId),
            'admin_regional',
            'regional',
            '12'
        );

        $catatan = DB::connection('kopdes_national')->table('audit_log')->where('aksi', 'peran.tetapkan')->first();
        $this->assertNotNull($catatan);
        $this->assertSame($adminId, (int) $catatan->pelaku_user_id);
        $this->assertSame((string) $targetId, $catatan->id_target);
        $this->assertStringContainsString('admin_regional', (string) $catatan->rincian);
    }

    public function test_pencabutan_token_tercatat_dengan_jumlahnya(): void
    {
        $userId = $this->akunUji('Pengguna Api', 'pengguna.api@uji.test');
        $layanan = app(ApiTokenService::class);
        $layanan->terbitkan($userId, 'Aplikasi uji');

        $layanan->cabutSemua($userId);

        $catatan = DB::connection('kopdes_national')->table('audit_log')->where('aksi', 'token_api.cabut')->first();
        $this->assertNotNull($catatan);
        $this->assertSame(1, json_decode((string) $catatan->rincian, true)['jumlah']);
    }

    public function test_akun_ditahan_setelah_sepuluh_kegagalan_walaupun_alamat_berganti(): void
    {
        $this->akunUji('Akun Uji', 'akun.uji@uji.test');

        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit('akun:akun.uji@uji.test', 900);
        }

        $this->post('/masuk', ['email' => 'akun.uji@uji.test', 'password' => 'rahasia-uji-2026'])
            ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan untuk akun ini. Coba lagi dalam beberapa menit.']);

        $this->assertGuest();
    }

    public function test_kebijakan_menolak_sandi_pendek_dan_yang_memuat_email(): void
    {
        $kebijakan = new KebijakanSandiService;

        $this->assertNotEmpty($kebijakan->masalah('pendek1', 'admin@uji.test'));
        $this->assertNotEmpty($kebijakan->masalah('admin-kopi-2026', 'admin@uji.test'));
        $this->assertNotEmpty($kebijakan->masalah('sandi-tanpa-angka-panjang', 'admin@uji.test'));
        $this->assertSame([], $kebijakan->masalah('Kopi-Hangat-2026', 'admin@uji.test'));
    }

    public function test_perintah_atur_sandi_menyimpan_sandi_dan_mencatat_audit(): void
    {
        $this->akunUji('Sandi Uji', 'sandi.uji@uji.test');

        $this->artisan('kopdes:atur-sandi', ['email' => 'sandi.uji@uji.test'])
            ->expectsQuestion('Kata sandi baru', 'Kopi-Hangat-2026')
            ->expectsQuestion('Ulangi kata sandi baru', 'Kopi-Hangat-2026')
            ->assertExitCode(0);

        $akun = DB::connection('kopdes_national')->table('users')->where('email', 'sandi.uji@uji.test')->first();
        $this->assertTrue(Hash::check('Kopi-Hangat-2026', $akun->password));
        $this->assertSame(1, DB::connection('kopdes_national')->table('audit_log')->where('aksi', 'kata_sandi.atur')->count());
    }

    public function test_perintah_atur_sandi_menolak_sandi_lemah(): void
    {
        $this->akunUji('Lemah Uji', 'lemah.uji@uji.test');

        $this->artisan('kopdes:atur-sandi', ['email' => 'lemah.uji@uji.test'])
            ->expectsQuestion('Kata sandi baru', 'pendek1')
            ->expectsQuestion('Ulangi kata sandi baru', 'pendek1')
            ->assertExitCode(1);

        $this->assertSame(0, DB::connection('kopdes_national')->table('audit_log')->where('aksi', 'kata_sandi.atur')->count());
    }
}
