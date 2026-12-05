<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Mengelola data identitas koperasi di satu database regional.
 *
 * Koneksi selalu diterima sebagai parameter. Nilai ini harus berasal dari RegionalDatabaseManager,
 * bukan dari input pengguna.
 *
 * Aturan:
 * - Satu organisasi nasional hanya boleh terdaftar sebagai satu koperasi atau satu unit.
 * - Unit harus berada di bawah koperasi yang sudah ada.
 */
class RegionalCooperativeService
{
    public function tambahKoperasi(string $connection, string $organizationId, string $nama, string $kodeProvinsi): string
    {
        $db = DB::connection($connection);

        if ($db->table('cooperatives')->where('organization_id', $organizationId)->exists()) {
            throw new InvalidArgumentException('Organisasi ini sudah terdaftar sebagai koperasi.');
        }

        $id = (string) Str::uuid();

        $db->table('cooperatives')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'name' => $nama,
            'province_code' => $kodeProvinsi,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function tambahUnit(string $connection, string $cooperativeId, string $organizationId, string $kodeDesa, string $nama): string
    {
        $db = DB::connection($connection);

        if (! $db->table('cooperatives')->where('id', $cooperativeId)->exists()) {
            throw new InvalidArgumentException('Koperasi induk tidak ditemukan.');
        }

        if ($db->table('cooperative_units')->where('organization_id', $organizationId)->exists()) {
            throw new InvalidArgumentException('Organisasi ini sudah terdaftar sebagai unit.');
        }

        $id = (string) Str::uuid();

        $db->table('cooperative_units')->insert([
            'id' => $id,
            'cooperative_id' => $cooperativeId,
            'organization_id' => $organizationId,
            'village_code' => $kodeDesa,
            'name' => $nama,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
