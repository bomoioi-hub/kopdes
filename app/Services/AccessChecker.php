<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Memeriksa apakah seorang pengguna punya izin tertentu dalam cakupan tertentu.
 *
 * Aturan cakupan:
 * - Peran dengan cakupan 'national' berlaku untuk semua wilayah dan organisasi.
 * - Peran dengan cakupan lain (misalnya 'regional') hanya berlaku jika kode cakupannya sama
 *   dengan kode yang diminta. Peran regional provinsi 12 tidak berlaku untuk provinsi 14.
 * - Akun yang tidak aktif tidak punya izin apa pun.
 */
class AccessChecker
{
    private const NATIONAL_CONNECTION = 'kopdes_national';

    public function can(User $user, string $permission, string $scopeType = 'national', ?string $scopeCode = null): bool
    {
        if ($user->status !== 'aktif') {
            return false;
        }

        return DB::connection(self::NATIONAL_CONNECTION)
            ->table('user_roles as ur')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $user->id)
            ->where('p.name', $permission)
            ->where(function ($query) use ($scopeType, $scopeCode) {
                $query->where('ur.scope_type', 'national');

                if ($scopeType !== 'national') {
                    $query->orWhere(function ($q) use ($scopeType, $scopeCode) {
                        $q->where('ur.scope_type', $scopeType)
                            ->where('ur.scope_code', $scopeCode);
                    });
                }
            })
            ->exists();
    }
}
