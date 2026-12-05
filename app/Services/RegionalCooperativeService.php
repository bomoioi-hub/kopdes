<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Mengelola data identitas koperasi di satu database regional.
 *
 * Koneksi regional selalu diterima sebagai parameter. Nilai ini harus berasal dari
 * RegionalDatabaseManager, bukan dari input pengguna.
 *
 * Setiap pendaftaran diperiksa terhadap database nasional, karena organisasi dan wilayah
 * tersimpan di sana:
 * - Organisasi harus ada, bertipe sesuai (induk atau unit), dan berada di provinsi yang sama.
 * - Unit harus berada di bawah koperasi induk yang sudah terdaftar, dan desanya harus ada.
 * - Satu organisasi hanya boleh terdaftar sekali.
 */
class RegionalCooperativeService
{
    private const NATIONAL = 'kopdes_national';

    public function tambahKoperasi(string $connection, string $organizationId, string $nama, string $kodeProvinsi): string
    {
        $db = DB::connection($connection);

        if ($db->table('cooperatives')->where('organization_id', $organizationId)->exists()) {
            throw new InvalidArgumentException('Organisasi ini sudah terdaftar sebagai koperasi.');
        }

        $this->pastikanOrganisasiNasional($organizationId, 'kopdes_induk', $kodeProvinsi, null);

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

        $koperasi = $db->table('cooperatives')->where('id', $cooperativeId)->first();

        if ($koperasi === null) {
            throw new InvalidArgumentException('Koperasi induk tidak ditemukan.');
        }

        if ($db->table('cooperative_units')->where('organization_id', $organizationId)->exists()) {
            throw new InvalidArgumentException('Organisasi ini sudah terdaftar sebagai unit.');
        }

        $this->pastikanOrganisasiNasional($organizationId, 'kopdes_unit', $koperasi->province_code, $koperasi->organization_id);

        if (! DB::connection(self::NATIONAL)->table('villages')->where('code', $kodeDesa)->exists()) {
            throw new InvalidArgumentException("Desa/kelurahan dengan kode {$kodeDesa} tidak ditemukan.");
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

    /**
     * Memastikan organisasi ada di database nasional dengan tipe, provinsi, dan induk yang sesuai.
     */
    private function pastikanOrganisasiNasional(string $organizationId, string $tipe, string $kodeProvinsi, ?string $indukId): void
    {
        $organisasi = DB::connection(self::NATIONAL)->table('organizations')->where('id', $organizationId)->first();

        if ($organisasi === null) {
            throw new InvalidArgumentException('Organisasi tidak ditemukan di database nasional.');
        }

        if ($organisasi->type !== $tipe) {
            throw new InvalidArgumentException("Organisasi harus bertipe {$tipe}, bukan {$organisasi->type}.");
        }

        if ($organisasi->province_code !== $kodeProvinsi) {
            throw new InvalidArgumentException('Organisasi berada di provinsi yang berbeda dengan koperasi induk.');
        }

        if ($indukId !== null && $organisasi->parent_id !== $indukId) {
            throw new InvalidArgumentException('Unit tidak berada di bawah koperasi induk yang dipilih.');
        }
    }

    /**
     * Mengisi koordinat lokasi koperasi untuk peta persebaran. Koordinat dibatasi pada rentang bumi yang valid.
     */
    public function tetapkanKoordinat(string $connection, string $cooperativeId, float $lintang, float $bujur): void
    {
        if ($lintang < -90 || $lintang > 90 || $bujur < -180 || $bujur > 180) {
            throw new InvalidArgumentException('Koordinat berada di luar rentang yang valid.');
        }

        $diperbarui = DB::connection($connection)->table('cooperatives')
            ->where('id', $cooperativeId)
            ->update([
                'latitude' => round($lintang, 7),
                'longitude' => round($bujur, 7),
                'updated_at' => now(),
            ]);

        if ($diperbarui === 0) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan di database regional ini.');
        }
    }
}
