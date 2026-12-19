<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Memeriksa apakah seorang pengguna punya izin tertentu dalam cakupan tertentu.
 *
 * Aturan cakupan:
 * - Peran nasional berlaku untuk semua wilayah dan organisasi.
 * - Peran regional berlaku untuk semua organisasi di provinsi yang sama.
 * - Peran organisasi berlaku untuk organisasi itu sendiri dan semua unit di bawahnya
 *   (menurut rantai parent_id). Admin koperasi induk melihat unit-unitnya, tetapi
 *   admin unit tidak melihat koperasi induknya atau unit saudaranya.
 * - Akun yang tidak aktif tidak punya izin apa pun.
 */
class AccessChecker
{
    private const NATIONAL_CONNECTION = 'kopdes_national';

    public function can(User $user, string $permission, string $scopeType = 'national', ?string $scopeCode = null): bool
    {
        $namaPeran = $this->rolesCovering($user, $scopeType, $scopeCode);

        if ($namaPeran === []) {
            return false;
        }

        return DB::connection(self::NATIONAL_CONNECTION)
            ->table('role_permissions as rp')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('r.name', $namaPeran)
            ->where('p.name', $permission)
            ->exists();
    }

    /**
     * Nama-nama peran yang berlaku untuk cakupan yang diminta.
     *
     * @return array<int, string>
     */
    public function rolesCovering(User $user, string $scopeType, ?string $scopeCode): array
    {
        if ($user->status !== 'aktif') {
            return [];
        }

        $db = DB::connection(self::NATIONAL_CONNECTION);

        $query = $db->table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id);

        $query->where(function ($w) use ($db, $scopeType, $scopeCode) {
            $w->where('ur.scope_type', 'national');

            if ($scopeType === 'regional') {
                $w->orWhere(function ($q) use ($scopeCode) {
                    $q->where('ur.scope_type', 'regional')->where('ur.scope_code', $scopeCode);
                });
            }

            if ($scopeType === 'organization') {
                $provinsi = $db->table('organizations')->where('id', $scopeCode)->value('province_code');

                if ($provinsi !== null) {
                    $w->orWhere(function ($q) use ($provinsi) {
                        $q->where('ur.scope_type', 'regional')->where('ur.scope_code', $provinsi);
                    });
                }

                $leluhur = $this->leluhurOrganisasi($db, $scopeCode);

                $w->orWhere(function ($q) use ($leluhur) {
                    $q->where('ur.scope_type', 'organization')->whereIn('ur.scope_code', $leluhur);
                });
            }
        });

        return $query->pluck('r.name')->unique()->values()->all();
    }

    /**
     * Menelusuri rantai parent_id dari organisasi sampai ke atas, termasuk organisasi itu sendiri.
     *
     * Sengaja tidak memakai tabel organization_hierarchy: tabel itu belum dirawat oleh kode mana pun,
     * sehingga bisa tertinggal dan memberi izin yang salah. Rantai parent_id selalu jujur karena
     * itulah sumber kebenaran struktur organisasi.
     *
     * @return array<int, string>
     */
    private function leluhurOrganisasi($db, string $organisasiId): array
    {
        $hasil = [];
        $sekarang = $organisasiId;

        while ($sekarang !== null && ! in_array($sekarang, $hasil, true)) {
            $hasil[] = $sekarang;
            $sekarang = $db->table('organizations')->where('id', $sekarang)->value('parent_id');
        }

        return $hasil;
    }
}
