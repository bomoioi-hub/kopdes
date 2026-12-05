<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Menguji login dan pemeriksaan hak akses. Database nasional memakai SQLite dalam memori.
 */
class LoginDanAksesTest extends TestCase
{
    private const NATIONAL = 'kopdes_national';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.kopdes_national' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);

        DB::purge(self::NATIONAL);

        $this->artisan('migrate', [
            '--database' => self::NATIONAL,
            '--path' => 'database/migrations/national',
        ])->assertSuccessful();
    }

    private function buatPengguna(string $email, string $status = 'aktif'): User
    {
        $id = DB::connection(self::NATIONAL)->table('users')->insertGetId([
            'name' => 'Pengguna Uji',
            'email' => $email,
            'password' => Hash::make('rahasia-uji'),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::find($id);
    }

    private function beriPeran(User $user, string $namaPeran, array $izin, string $scopeType = 'national', ?string $scopeCode = null): void
    {
        $roleId = DB::connection(self::NATIONAL)->table('roles')->insertGetId([
            'name' => $namaPeran, 'label' => $namaPeran, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($izin as $nama) {
            $permId = DB::connection(self::NATIONAL)->table('permissions')->where('name', $nama)->value('id')
                ?? DB::connection(self::NATIONAL)->table('permissions')->insertGetId([
                    'name' => $nama, 'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::connection(self::NATIONAL)->table('role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permId,
            ]);
        }

        DB::connection(self::NATIONAL)->table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'scope_type' => $scopeType,
            'scope_code' => $scopeCode,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_login_berhasil_mengarah_ke_dashboard(): void
    {
        $this->buatPengguna('kasir@uji.test');

        $this->post('/masuk', ['email' => 'kasir@uji.test', 'password' => 'rahasia-uji'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_kata_sandi_salah_ditolak(): void
    {
        $this->buatPengguna('kasir@uji.test');

        $this->post('/masuk', ['email' => 'kasir@uji.test', 'password' => 'salah'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_dashboard_hanya_untuk_yang_sudah_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/masuk');
    }

    public function test_peran_nasional_berlaku_untuk_semua_provinsi(): void
    {
        $user = $this->buatPengguna('nasional@uji.test');
        $this->beriPeran($user, 'admin_nasional', ['wilayah.kelola']);

        $this->assertTrue(app(AccessChecker::class)->can($user, 'wilayah.kelola', 'regional', '14'));
    }

    public function test_peran_regional_tidak_berlaku_untuk_provinsi_lain(): void
    {
        $user = $this->buatPengguna('regional12@uji.test');
        $this->beriPeran($user, 'admin_regional', ['stok.lihat'], 'regional', '12');

        $checker = app(AccessChecker::class);

        $this->assertTrue($checker->can($user, 'stok.lihat', 'regional', '12'));
        $this->assertFalse($checker->can($user, 'stok.lihat', 'regional', '14'));
    }

    public function test_izin_yang_tidak_diberikan_ditolak(): void
    {
        $user = $this->buatPengguna('kasir@uji.test');
        $this->beriPeran($user, 'kasir', ['penjualan.buat'], 'regional', '12');

        $this->assertFalse(app(AccessChecker::class)->can($user, 'wilayah.kelola', 'regional', '12'));
    }

    public function test_akun_nonaktif_tidak_punya_akses(): void
    {
        $user = $this->buatPengguna('nonaktif@uji.test', 'nonaktif');
        $this->beriPeran($user, 'admin_nasional', ['wilayah.kelola']);

        $this->assertFalse(app(AccessChecker::class)->can($user, 'wilayah.kelola'));
    }
}
