<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessChecker;
use App\Services\RoleAssignmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Database\Seeders\AccessSeeder;
use Tests\TestCase;

/**
 * Menguji aturan berjenjang: siapa boleh membentuk peran apa, dan di cakupan mana.
 */
class PembentukanPeranTest extends TestCase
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

        (new AccessSeeder)->run();
    }

    private function buatPengguna(string $email): User
    {
        $id = DB::connection(self::NATIONAL)->table('users')->insertGetId([
            'name' => $email,
            'email' => $email,
            'password' => Hash::make('rahasia-uji'),
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::find($id);
    }

    private function beriPeranLangsung(User $user, string $namaPeran, string $scopeType, ?string $scopeCode = null): void
    {
        DB::connection(self::NATIONAL)->table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => DB::connection(self::NATIONAL)->table('roles')->where('name', $namaPeran)->value('id'),
            'scope_type' => $scopeType,
            'scope_code' => $scopeCode,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function layanan(): RoleAssignmentService
    {
        return app(RoleAssignmentService::class);
    }

    public function test_admin_nasional_membentuk_admin_regional(): void
    {
        $admin = $this->buatPengguna('nasional@uji.test');
        $this->beriPeranLangsung($admin, 'admin_nasional', 'national');
        $target = $this->buatPengguna('regional12@uji.test');

        $this->layanan()->assign($admin, $target, 'admin_regional', 'regional', '12');

        $this->assertTrue(app(AccessChecker::class)->can($target, 'wilayah.lihat', 'regional', '12'));
        $this->assertFalse(app(AccessChecker::class)->can($target, 'wilayah.lihat', 'regional', '14'));
    }

    public function test_admin_regional_tidak_boleh_membentuk_admin_nasional(): void
    {
        $admin = $this->buatPengguna('regional12@uji.test');
        $this->beriPeranLangsung($admin, 'admin_regional', 'regional', '12');
        $target = $this->buatPengguna('target@uji.test');

        $this->expectException(AuthorizationException::class);

        $this->layanan()->assign($admin, $target, 'admin_nasional', 'national');
    }

    public function test_admin_regional_membentuk_admin_kopdes_induk_di_provinsinya(): void
    {
        $admin = $this->buatPengguna('regional12@uji.test');
        $this->beriPeranLangsung($admin, 'admin_regional', 'regional', '12');
        $target = $this->buatPengguna('induk@uji.test');

        $this->layanan()->assign($admin, $target, 'admin_kopdes_induk', 'regional', '12');

        $this->assertTrue(app(AccessChecker::class)->can($target, 'unit.lihat', 'regional', '12'));
    }

    public function test_admin_regional_tidak_bisa_membentuk_di_provinsi_lain(): void
    {
        $admin = $this->buatPengguna('regional12@uji.test');
        $this->beriPeranLangsung($admin, 'admin_regional', 'regional', '12');
        $target = $this->buatPengguna('induk14@uji.test');

        $this->expectException(AuthorizationException::class);

        $this->layanan()->assign($admin, $target, 'admin_kopdes_induk', 'regional', '14');
    }

    public function test_peran_tanpa_izin_penetapan_tidak_bisa_membentuk_peran(): void
    {
        $admin = $this->buatPengguna('unit@uji.test');
        $this->beriPeranLangsung($admin, 'admin_unit', 'regional', '12');
        $target = $this->buatPengguna('target@uji.test');

        $this->expectException(AuthorizationException::class);

        $this->layanan()->assign($admin, $target, 'admin_unit', 'regional', '12');
    }

    public function test_cakupan_nasional_tidak_boleh_memakai_kode(): void
    {
        $admin = $this->buatPengguna('nasional@uji.test');
        $this->beriPeranLangsung($admin, 'admin_nasional', 'national');
        $target = $this->buatPengguna('target@uji.test');

        $this->expectException(\InvalidArgumentException::class);

        $this->layanan()->assign($admin, $target, 'admin_regional', 'national', '12');
    }

    public function test_penetapan_yang_sama_tidak_membuat_data_ganda(): void
    {
        $admin = $this->buatPengguna('nasional@uji.test');
        $this->beriPeranLangsung($admin, 'admin_nasional', 'national');
        $target = $this->buatPengguna('target@uji.test');

        $this->layanan()->assign($admin, $target, 'admin_regional', 'regional', '12');
        $this->layanan()->assign($admin, $target, 'admin_regional', 'regional', '12');

        $jumlah = DB::connection(self::NATIONAL)->table('user_roles')
            ->where('user_id', $target->id)->count();

        $this->assertSame(1, $jumlah);
    }
}
