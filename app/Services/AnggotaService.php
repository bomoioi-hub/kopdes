<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pendaftaran dan status anggota koperasi di database regional.
 *
 * Aturan:
 * - Anggota didaftarkan di sebuah unit. Hanya admin unit (izin anggota.kelola) yang bisa mendaftarkan.
 *   Koperasi induk tidak mengelola anggota secara langsung; ia hanya melihat ringkasannya.
 * - Nomor anggota berurutan per koperasi dan tidak pernah dipakai ulang, meskipun anggota keluar.
 * - Anggota yang nonaktif tidak bisa menerima setoran atau penarikan.
 */
class AnggotaService
{
    public function __construct(private AccessChecker $access)
    {
    }

    public function daftarkan(User $pengguna, string $connection, string $cooperativeId, string $unitId, string $nama, ?string $telepon = null, ?string $alamat = null): string
    {
        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $cooperativeId, $unitId, $nama, $telepon, $alamat, $pengguna) {
            $unit = $db->table('cooperative_units')
                ->where('id', $unitId)
                ->where('cooperative_id', $cooperativeId)
                ->first();

            if ($unit === null) {
                throw new InvalidArgumentException('Unit tidak berada di bawah koperasi ini.');
            }

            if (! $this->access->can($pengguna, 'anggota.kelola', 'organization', $unit->organization_id)) {
                throw new AuthorizationException('Akun ini tidak memiliki izin mengelola anggota di unit tersebut.');
            }

            $nama = trim($nama);

            if ($nama === '') {
                throw new InvalidArgumentException('Nama anggota wajib diisi.');
            }

            // Kunci baris koperasi supaya dua pendaftaran bersamaan tidak mendapat nomor yang sama.
            $db->table('cooperatives')->where('id', $cooperativeId)->lockForUpdate()->first();

            $nomorTerakhir = (int) $db->table('members')
                ->where('cooperative_id', $cooperativeId)
                ->max('member_number');

            $id = (string) Str::uuid();

            $db->table('members')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'cooperative_unit_id' => $unitId,
                'member_number' => str_pad((string) ($nomorTerakhir + 1), 6, '0', STR_PAD_LEFT),
                'name' => $nama,
                'phone' => $telepon,
                'address' => $alamat,
                'status' => 'aktif',
                'joined_at' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });
    }

    public function nonaktifkan(User $pengguna, string $connection, string $cooperativeId, string $anggotaId): void
    {
        $db = DB::connection($connection);

        $db->transaction(function () use ($db, $cooperativeId, $anggotaId, $pengguna) {
            $anggota = $this->kunciAnggota($db, $cooperativeId, $anggotaId);
            $this->periksaIzin($pengguna, $db, $anggota);

            $db->table('members')
                ->where('id', $anggotaId)
                ->update(['status' => 'nonaktif', 'updated_at' => now()]);
        });
    }

    public function kunciAnggota(Connection $db, string $cooperativeId, string $anggotaId): object
    {
        $anggota = $db->table('members')
            ->where('id', $anggotaId)
            ->where('cooperative_id', $cooperativeId)
            ->lockForUpdate()
            ->first();

        if ($anggota === null) {
            throw new InvalidArgumentException('Anggota tidak ditemukan di koperasi ini.');
        }

        return $anggota;
    }

    public function periksaIzin(User $pengguna, Connection $db, object $anggota): void
    {
        $organisasiUnit = $db->table('cooperative_units')
            ->where('id', $anggota->cooperative_unit_id)
            ->value('organization_id');

        if (! $this->access->can($pengguna, 'anggota.kelola', 'organization', $organisasiUnit)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin mengelola anggota di unit tersebut.');
        }
    }
}
