<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Registri kunci publik manajer kopdes. Hanya kunci publik yang disimpan di database nasional.
 */
class KunciManajerService
{
    private const NATIONAL_CONNECTION = 'kopdes_national';

    public function daftarkan(int $userId, string $signPublic, string $boxPublic): void
    {
        $this->periksaKunci($signPublic);
        $this->periksaKunci($boxPublic);

        $ada = DB::connection(self::NATIONAL_CONNECTION)->table('users')->where('id', $userId)->exists();

        if (! $ada) {
            throw new InvalidArgumentException('Akun tidak ditemukan.');
        }

        DB::connection(self::NATIONAL_CONNECTION)->table('manager_public_keys')->updateOrInsert(
            ['user_id' => $userId],
            [
                'sign_public_key' => $signPublic,
                'box_public_key' => $boxPublic,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    /**
     * @return array{sign_public: string, box_public: string}|null
     */
    public function ambil(int $userId): ?array
    {
        $baris = DB::connection(self::NATIONAL_CONNECTION)->table('manager_public_keys')->where('user_id', $userId)->first();

        if ($baris === null) {
            return null;
        }

        return ['sign_public' => $baris->sign_public_key, 'box_public' => $baris->box_public_key];
    }

    private function periksaKunci(string $base64): void
    {
        $biner = base64_decode($base64, true);

        if ($biner === false || strlen($biner) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new InvalidArgumentException('Kunci publik harus berupa base64 dari 32 byte.');
        }
    }
}
