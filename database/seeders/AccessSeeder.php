<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi tabel roles, permissions, dan role_permissions di database nasional
 * sesuai config/kopdes.php. Aman dijalankan berulang kali, karena memakai updateOrInsert.
 */
class AccessSeeder extends Seeder
{
    private const NATIONAL = 'kopdes_national';

    public function run(): void
    {
        $db = DB::connection(self::NATIONAL);

        foreach (config('kopdes.roles') as $namaPeran => $definisi) {
            $db->table('roles')->updateOrInsert(
                ['name' => $namaPeran],
                ['label' => $definisi['label'], 'created_at' => now(), 'updated_at' => now()]
            );

            $roleId = $db->table('roles')->where('name', $namaPeran)->value('id');

            foreach ($definisi['permissions'] as $namaIzin) {
                $db->table('permissions')->updateOrInsert(
                    ['name' => $namaIzin],
                    ['created_at' => now(), 'updated_at' => now()]
                );

                $permissionId = $db->table('permissions')->where('name', $namaIzin)->value('id');

                $db->table('role_permissions')->updateOrInsert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ], []);
            }
        }
    }
}
