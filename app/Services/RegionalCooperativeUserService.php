<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Mengelola pengguna yang bertugas di koperasi atau unit tertentu, di satu database regional.
 *
 * Aturan:
 * - Akun harus ada dan aktif di database nasional.
 * - Akun harus sudah memegang peran yang berlaku untuk koperasi atau unit tujuan.
 *   Peran itu diberikan lebih dulu oleh atasannya lewat RoleAssignmentService.
 * - Unit harus berada di bawah koperasi yang dipilih.
 * - Satu akun tidak boleh terdaftar dua kali di tempat yang sama.
 *
 * Hanya nama yang disalin dari database nasional. Data akun lainnya tetap di nasional.
 */
class RegionalCooperativeUserService
{
    private const NATIONAL = 'kopdes_national';

    public function __construct(private AccessChecker $access)
    {
    }

    public function tambahPengguna(string $connection, int $nationalUserId, string $cooperativeId, ?string $unitId = null): int
    {
        $db = DB::connection($connection);

        $koperasi = $db->table('cooperatives')->where('id', $cooperativeId)->first();

        if ($koperasi === null) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan.');
        }

        $organisasiId = $koperasi->organization_id;

        if ($unitId !== null) {
            $unit = $db->table('cooperative_units')->where('id', $unitId)->first();

            if ($unit === null || $unit->cooperative_id !== $cooperativeId) {
                throw new InvalidArgumentException('Unit tidak berada di bawah koperasi yang dipilih.');
            }

            $organisasiId = $unit->organization_id;
        }

        $akunNasional = DB::connection(self::NATIONAL)->table('users')->where('id', $nationalUserId)->first();

        if ($akunNasional === null || $akunNasional->status !== 'aktif') {
            throw new InvalidArgumentException('Akun tidak ditemukan atau tidak aktif.');
        }

        $user = User::on(self::NATIONAL)->find($nationalUserId);

        if (! $this->memilikiPeranDi($user, $organisasiId)) {
            throw new InvalidArgumentException('Akun ini belum memiliki peran di koperasi atau unit tujuan.');
        }

        $sudahAda = $db->table('cooperative_users')
            ->where('national_user_id', $nationalUserId)
            ->where('cooperative_id', $cooperativeId)
            ->where('cooperative_unit_id', $unitId)
            ->exists();

        if ($sudahAda) {
            throw new InvalidArgumentException('Akun ini sudah terdaftar di tempat tersebut.');
        }

        return $db->table('cooperative_users')->insertGetId([
            'national_user_id' => $nationalUserId,
            'name' => $akunNasional->name,
            'cooperative_id' => $cooperativeId,
            'cooperative_unit_id' => $unitId,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function memilikiPeranDi(User $user, string $organisasiId): bool
    {
        return $this->access->rolesCovering($user, 'organization', $organisasiId) !== [];
    }
}
