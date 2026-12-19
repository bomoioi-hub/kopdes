<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Services\RegionalDatabaseManager;

/**
 * Menyiapkan data uji lengkap: wilayah, organisasi, akun nasional, dan satu database regional.
 * Dipakai bersama MenyiapkanDatabaseNasional, dan keduanya harus dipanggil lebih dulu.
 */
trait MenyiapkanDataWilayahUji
{
    protected const UJI_INDUK = '11111111-1111-4111-8111-111111111111';
    protected const UJI_UNIT = '22222222-2222-4222-8222-222222222222';
    protected const UJI_INDUK_LAIN = '33333333-3333-4333-8333-333333333333';
    protected const UJI_UNIT_LAIN = '44444444-4444-4444-8444-444444444444';
    protected const UJI_DESA = '1201010001';

    /**
     * @return string nama koneksi regional yang sudah siap dipakai
     */
    protected function siapkanDataWilayahDanRegional(): string
    {
        $nasional = DB::connection('kopdes_national');

        $nasional->table('provinces')->insert([
            'code' => '12', 'name' => 'Sumatera Utara', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $nasional->table('regencies')->insert([
            'code' => '1201', 'province_code' => '12', 'name' => 'Tapanuli Selatan', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $nasional->table('districts')->insert([
            'code' => '120101', 'regency_code' => '1201', 'name' => 'Sayur Matua', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $nasional->table('villages')->insert([
            'code' => self::UJI_DESA, 'district_code' => '120101', 'name' => 'Desa Uji', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->organisasiUji(self::UJI_INDUK, 'kopdes_induk', null);
        $this->organisasiUji(self::UJI_UNIT, 'kopdes_unit', self::UJI_INDUK);
        $this->organisasiUji(self::UJI_INDUK_LAIN, 'kopdes_induk', null);
        $this->organisasiUji(self::UJI_UNIT_LAIN, 'kopdes_unit', self::UJI_INDUK_LAIN);

        $idRegional = $nasional->table('regional_databases')->insertGetId([
            'province_code' => '12',
            'name' => 'Regional Sumut',
            'connection_name' => 'kopdes_regional_12',
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $nasional->table('regional_database_credentials')->insert([
            'regional_database_id' => $idRegional,
            'encrypted_credentials' => Crypt::encryptString(json_encode($this->kredensialRegionalUji())),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $koneksi = app(RegionalDatabaseManager::class)->connectionFor('12');
        $this->siapkanDatabaseRegional($koneksi);

        return $koneksi;
    }

    protected function organisasiUji(string $id, string $tipe, ?string $induk): void
    {
        DB::connection('kopdes_national')->table('organizations')->insert([
            'id' => $id,
            'parent_id' => $induk,
            'type' => $tipe,
            'name' => "Organisasi {$id}",
            'province_code' => '12',
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function akunUji(string $nama, string $status = 'aktif'): int
    {
        return DB::connection('kopdes_national')->table('users')->insertGetId([
            'name' => $nama,
            'email' => strtolower(str_replace(' ', '.', $nama)).'@uji.test',
            'password' => Hash::make('rahasia-uji'),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function beriPeranUji(int $userId, string $namaPeran, string $scopeType, ?string $scopeCode = null): void
    {
        $nasional = DB::connection('kopdes_national');

        $nasional->table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => $nasional->table('roles')->where('name', $namaPeran)->value('id'),
            'scope_type' => $scopeType,
            'scope_code' => $scopeCode,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
