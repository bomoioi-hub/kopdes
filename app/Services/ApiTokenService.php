<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Penerbitan, pemeriksaan, dan pencabutan token API. Token ditampilkan sekali saat dibuat dan tidak pernah disimpan
 * dalam bentuk asli. Masa berlaku 30 hari sesuai keputusan di docs/RENCANA-API.md.
 */
class ApiTokenService
{
    public const MASA_BERLAKU_HARI = 30;

    private const KONEKSI = 'kopdes_national';

    private const AWALAN = 'kpd_';

    /**
     * @return string token asli. Nilai ini hanya ditampilkan sekali dan tidak bisa dipulihkan dari database.
     */
    public function terbitkan(int $userId, string $nama, ?int $pelakuId = null): string
    {
        $token = self::AWALAN.bin2hex(random_bytes(32));

        DB::connection(self::KONEKSI)->table('api_tokens')->insert([
            'user_id' => $userId,
            'nama' => $nama,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::MASA_BERLAKU_HARI),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(AuditService::class)->catat($pelakuId, 'token_api.terbitkan', 'user', (string) $userId, ['nama' => $nama]);

        return $token;
    }

    /**
     * Mengembalikan akun pemilik token jika token masih berlaku, belum dicabut, dan akunnya aktif.
     */
    public function autentikasi(string $token): ?User
    {
        if (! str_starts_with($token, self::AWALAN)) {
            return null;
        }

        $baris = DB::connection(self::KONEKSI)->table('api_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first(['id', 'user_id']);

        if ($baris === null) {
            return null;
        }

        $user = User::on(self::KONEKSI)->where('status', 'aktif')->find($baris->user_id);

        if ($user === null) {
            return null;
        }

        DB::connection(self::KONEKSI)->table('api_tokens')->where('id', $baris->id)
            ->update(['terakhir_dipakai_at' => now()]);

        return $user;
    }

    /**
     * Mencabut semua token aktif milik satu akun. Dipanggil saat penunjukan pengurus berakhir.
     */
    public function cabutSemua(int $userId, ?int $pelakuId = null): int
    {
        $jumlah = DB::connection(self::KONEKSI)->table('api_tokens')
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        if ($jumlah > 0) {
            app(AuditService::class)->catat($pelakuId, 'token_api.cabut', 'user', (string) $userId, ['jumlah' => $jumlah]);
        }

        return $jumlah;
    }
}
