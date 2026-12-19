<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun jejak tingkat organisasi pengguna, misalnya "Sumatera Utara › Kopdes Maju Bersama › Unit Sei Rotan".
 *
 * Jejak ini hanya penanda di tampilan agar pengguna tahu sedang bekerja di tingkat mana.
 * Pemeriksaan izin tetap dilakukan oleh layanan dan controller masing-masing.
 */
class JejakOrganisasiService
{
    private const NATIONAL_CONNECTION = 'kopdes_national';

    /** Cakupan yang paling sempit didahulukan, karena itulah tempat pengguna paling sering bekerja. */
    private const URUTAN_CAKUPAN = ['organization' => 0, 'regional' => 1, 'national' => 2];

    /**
     * @return array{peran: ?string, jejak: array<int, string>}
     */
    public function untukPengguna(User $pengguna): array
    {
        $kosong = ['peran' => null, 'jejak' => []];

        if ($pengguna->status !== 'aktif') {
            return $kosong;
        }

        $db = DB::connection(self::NATIONAL_CONNECTION);

        $peran = $db->table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $pengguna->id)
            ->get(['r.label', 'ur.scope_type', 'ur.scope_code'])
            ->sortBy(fn ($baris) => self::URUTAN_CAKUPAN[$baris->scope_type] ?? 9)
            ->first();

        if ($peran === null) {
            return $kosong;
        }

        return ['peran' => $peran->label, 'jejak' => $this->jejak($peran->scope_type, $peran->scope_code)];
    }

    /**
     * @return array<int, string>
     */
    private function jejak(string $cakupan, ?string $kode): array
    {
        $db = DB::connection(self::NATIONAL_CONNECTION);

        if ($cakupan === 'regional' && $kode !== null) {
            return array_values(array_filter([$db->table('provinces')->where('code', $kode)->value('name')]));
        }

        if ($cakupan !== 'organization' || $kode === null) {
            return ['Nasional'];
        }

        $rantai = [];
        $id = $kode;
        $provinsi = null;

        // Naik dari organisasi pengguna ke induknya; struktur KOPDES paling dalam dua tingkat.
        for ($i = 0; $i < 3 && $id !== null; $i++) {
            $org = $db->table('organizations')->where('id', $id)->first(['name', 'parent_id', 'province_code']);

            if ($org === null) {
                break;
            }

            array_unshift($rantai, $org->name);
            $provinsi = $org->province_code;
            $id = $org->parent_id;
        }

        if ($provinsi !== null) {
            $nama = $db->table('provinces')->where('code', $provinsi)->value('name');

            if ($nama !== null) {
                array_unshift($rantai, $nama);
            }
        }

        return $rantai;
    }
}
