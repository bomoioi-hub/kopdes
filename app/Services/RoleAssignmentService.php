<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Menetapkan peran kepada pengguna lain, dengan aturan berjenjang:
 *
 * 1. Pemberi tugas harus punya izin 'peran.tetapkan' di cakupan peran yang akan diberikan.
 * 2. Peran yang diberikan harus termasuk daftar 'can_assign' dari salah satu peran pemberi tugas.
 *
 * Akibatnya, admin nasional membentuk admin regional, admin regional membentuk admin
 * koperasi induk di provinsinya, dan seterusnya. Tidak ada peran yang bisa membentuk
 * peran di atasnya.
 */
class RoleAssignmentService
{
    private const NATIONAL = 'kopdes_national';

    public function __construct(private AccessChecker $access)
    {
    }

    public function assign(User $actor, User $target, string $roleName, string $scopeType, ?string $scopeCode = null): void
    {
        $this->validateScope($scopeType, $scopeCode);

        if (! $this->access->can($actor, 'peran.tetapkan', $scopeType, $scopeCode)) {
            throw new AuthorizationException('Anda tidak berwenang menetapkan peran di cakupan ini.');
        }

        if (! in_array($roleName, $this->assignableBy($actor, $scopeType, $scopeCode), true)) {
            throw new AuthorizationException("Akun ini tidak boleh menetapkan peran {$roleName}.");
        }

        $db = DB::connection(self::NATIONAL);

        $roleId = $db->table('roles')->where('name', $roleName)->value('id');

        if ($roleId === null) {
            throw new InvalidArgumentException("Peran {$roleName} tidak ditemukan.");
        }

        $sudahAda = $db->table('user_roles')
            ->where('user_id', $target->id)
            ->where('role_id', $roleId)
            ->where('scope_type', $scopeType)
            ->where('scope_code', $scopeCode)
            ->exists();

        if (! $sudahAda) {
            $db->table('user_roles')->insert([
                'user_id' => $target->id,
                'role_id' => $roleId,
                'scope_type' => $scopeType,
                'scope_code' => $scopeCode,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function validateScope(string $scopeType, ?string $scopeCode): void
    {
        if (! in_array($scopeType, config('kopdes.scope_types'), true)) {
            throw new InvalidArgumentException("Jenis cakupan tidak dikenal: {$scopeType}");
        }

        if ($scopeType === 'national' && $scopeCode !== null) {
            throw new InvalidArgumentException('Cakupan nasional tidak boleh memakai kode.');
        }

        if ($scopeType !== 'national' && ($scopeCode === null || $scopeCode === '')) {
            throw new InvalidArgumentException('Cakupan selain nasional wajib memakai kode.');
        }
    }

    /**
     * Daftar peran yang boleh diberikan oleh pemberi tugas di cakupan tersebut.
     *
     * @return array<int, string>
     */
    private function assignableBy(User $actor, string $scopeType, ?string $scopeCode): array
    {
        $namaPeranPemberi = DB::connection(self::NATIONAL)
            ->table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $actor->id)
            ->where(function ($query) use ($scopeType, $scopeCode) {
                $query->where('ur.scope_type', 'national');

                if ($scopeType !== 'national') {
                    $query->orWhere(function ($q) use ($scopeType, $scopeCode) {
                        $q->where('ur.scope_type', $scopeType)
                            ->where('ur.scope_code', $scopeCode);
                    });
                }
            })
            ->pluck('r.name')
            ->all();

        $boleh = [];

        foreach ($namaPeranPemberi as $nama) {
            $boleh = array_merge($boleh, config("kopdes.roles.{$nama}.can_assign", []));
        }

        return array_values(array_unique($boleh));
    }
}
