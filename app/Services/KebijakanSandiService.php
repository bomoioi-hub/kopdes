<?php

namespace App\Services;

/**
 * Aturan kata sandi minimal untuk akun KOPDES. Aturan ini dipakai saat kata sandi diatur, bukan saat masuk,
 * sehingga akun lama tetap bisa masuk sampai kata sandinya diganti.
 */
class KebijakanSandiService
{
    public const PANJANG_MINIMAL = 12;

    /**
     * @return array<int, string> daftar masalah; kosong berarti kata sandi memenuhi kebijakan.
     */
    public function masalah(string $sandi, string $email): array
    {
        $masalah = [];

        if (mb_strlen($sandi) < self::PANJANG_MINIMAL) {
            $masalah[] = 'Kata sandi minimal '.self::PANJANG_MINIMAL.' karakter.';
        }

        if (! preg_match('/\pL/u', $sandi) || ! preg_match('/\d/', $sandi)) {
            $masalah[] = 'Kata sandi harus memuat huruf dan angka.';
        }

        $bagianEmail = strtolower(explode('@', $email)[0] ?? '');

        if (strlen($bagianEmail) >= 4 && str_contains(strtolower($sandi), $bagianEmail)) {
            $masalah[] = 'Kata sandi tidak boleh memuat bagian dari email.';
        }

        return $masalah;
    }
}
