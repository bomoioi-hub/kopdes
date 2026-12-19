<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessChecker;
use App\Services\RoleAssignmentService;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji aturan berjenjang: siapa boleh membentuk peran apa, dan di cakupan mana.
 */
class PembentukanPeranTest extends TestCase
{
    use MenyiapkanDatabaseNasional;

    private const NATIONAL = 'kopdes_national';

    private const INDUK_12 = '11111111-1111-4111-8111-111111111111';
    private const UNIT_12A = '22222222-2222-4222-8222-222222222222';
    private const INDUK_14 = '33333333-3333-4333-8333-333333333333';
    private const UNIT_14 = '44444444-4444-4444-8444-444444444444';

    protected function setUp(): void
    {
        parent::setUp();

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();

        $db = DB::connection(self::NATIONAL);
        foreach (['12' => 'Sumatera Utara', '14' => 'Riau'] as $kode => $nama) {
            $db->table('provinces')->insert([
                'code' => $kode, 'name' => $nama, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->buatOrganisasi(self::INDUK_12, 'kopdes_induk', '12');
        $this->buatOrganisasi(self::UNIT_12A, 'kopdes_unit', '12', self::INDUK_12);
        $this->buatOrganisasi(self::INDUK_14, 'kopdes_induk', '14');
        $this->buatOrganisasi(self::UNIT_14, 'kopdes_unit', '14', self::INDUK_14);
    }

    private function buatOrganisasi(string $id, string $tipe, string $provinsi, ?string $induk = null): void
    {
        $db = DB::connection(self::NATIONAL);

        $db->table('organizations')->insert([
            'id' => $id,
            'parent_id' => $induk,
            'type' => $tipe,
            'name' => "Organisasi {$id}",
            'province_code' => $provinsi,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Baris diri sendiri (kedalaman 0), lalu semua leluhur ditambah satu tingkat.
        $db->table('organization_hierarchy')->insert(['ancestor_id' => $id, 'descendant_id' => $id, 'depth' => 0]);

        if ($induk !== null) {
            $leluhur = $db->table('organization_hierarchy')->where('descendant_id', $induk)->get();

            foreach ($leluhur as $baris) {
                $db->table('organization_hierarchy')->insert([
                    'ancestor_id' => $baris->ancestor_id, 'descendant_id' => $id, 'depth' => $baris->depth + 1,
                ]);
            }
        }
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

    private function akses(): AccessChecker
    {
        return app(AccessChecker::class);
    }

    public function test_admin_nasional_membentuk_admin_regional(): void
    {
        $admin = $this->buatPengguna('nasional@uji.test');
        $this->beriPeranLangsung($admin, 'admin_nasional', 'national');
        $target = $this->buatPengguna('regional12@uji.test');

        $this->layanan()->assign($admin, $target, 'admin_regional', 'regional', '12');

        $this->assertTrue($this->akses()->can($target, 'wilayah.lihat', 'regional', '12'));
        $this->assertFalse($this->akses()->can($target, 'wilayah.lihat', 'regional', '14'));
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

        $this->layanan()->assign($admin, $target, 'admin_kopdes_induk', 'organization', self::INDUK_12);

        $this->assertTrue($this->akses()->can($target, 'unit.lihat', 'organization', self::INDUK_12));
        $this->assertFalse($this->akses()->can($target, 'unit.lihat', 'organization', self::INDUK_14));
    }

    public function test_admin_regional_tidak_bisa_membentuk_induk_di_provinsi_lain(): void
    {
        $admin = $this->buatPengguna('regional12@uji.test');
        $this->beriPeranLangsung($admin, 'admin_regional', 'regional', '12');
        $target = $this->buatPengguna('induk14@uji.test');

        $this->expectException(AuthorizationException::class);

        $this->layanan()->assign($admin, $target, 'admin_kopdes_induk', 'organization', self::INDUK_14);
    }

    public function test_admin_kopdes_induk_membentuk_admin_unit_di_bawahnya(): void
    {
        $admin = $this->buatPengguna('induk12@uji.test');
        $this->beriPeranLangsung($admin, 'admin_kopdes_induk', 'organization', self::INDUK_12);
        $target = $this->buatPengguna('unit12a@uji.test');

        $this->layanan()->assign($admin, $target, 'admin_unit', 'organization', self::UNIT_12A);

        $this->assertTrue($this->akses()->can($target, 'penjualan.buat', 'organization', self::UNIT_12A));
    }

    public function test_admin_kopdes_induk_tidak_bisa_membentuk_admin_unit_di_koperasi_lain(): void
    {
        $admin = $this->buatPengguna('induk12@uji.test');
        $this->beriPeranLangsung($admin, 'admin_kopdes_induk', 'organization', self::INDUK_12);
        $target = $this->buatPengguna('unit14@uji.test');

        $this->expectException(AuthorizationException::class);

        $this->layanan()->assign($admin, $target, 'admin_unit', 'organization', self::UNIT_14);
    }

    public function test_admin_unit_tidak_bisa_membentuk_peran(): void
    {
        $admin = $this->buatPengguna('unit12a@uji.test');
        $this->beriPeranLangsung($admin, 'admin_unit', 'organization', self::UNIT_12A);
        $target = $this->buatPengguna('target@uji.test');

        $this->expectException(AuthorizationException::class);

        $this->layanan()->assign($admin, $target, 'admin_unit', 'organization', self::UNIT_12A);
    }

    public function test_admin_unit_tidak_melihat_koperasi_induknya(): void
    {
        $unit = $this->buatPengguna('unit12a@uji.test');
        $this->beriPeranLangsung($unit, 'admin_unit', 'organization', self::UNIT_12A);

        $this->assertTrue($this->akses()->can($unit, 'penjualan.buat', 'organization', self::UNIT_12A));
        $this->assertFalse($this->akses()->can($unit, 'penjualan.buat', 'organization', self::INDUK_12));
    }

    public function test_peran_organisasi_tidak_boleh_memakai_cakupan_lain(): void
    {
        $admin = $this->buatPengguna('nasional@uji.test');
        $this->beriPeranLangsung($admin, 'admin_nasional', 'national');
        $target = $this->buatPengguna('target@uji.test');

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->assign($admin, $target, 'admin_kopdes_induk', 'regional', '12');
    }

    public function test_organisasi_yang_tidak_ada_ditolak(): void
    {
        $admin = $this->buatPengguna('nasional@uji.test');
        $this->beriPeranLangsung($admin, 'admin_nasional', 'national');
        $target = $this->buatPengguna('target@uji.test');

        $this->expectException(InvalidArgumentException::class);

        $this->layanan()->assign($admin, $target, 'admin_kopdes_induk', 'organization', '99999999-9999-4999-8999-999999999999');
    }

    public function test_cakupan_nasional_tidak_boleh_memakai_kode(): void
    {
        $admin = $this->buatPengguna('nasional@uji.test');
        $this->beriPeranLangsung($admin, 'admin_nasional', 'national');
        $target = $this->buatPengguna('target@uji.test');

        $this->expectException(InvalidArgumentException::class);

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
