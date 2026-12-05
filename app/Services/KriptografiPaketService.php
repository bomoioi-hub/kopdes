<?php

namespace App\Services;

use InvalidArgumentException;
use SodiumException;

/**
 * Enkripsi dan tanda tangan untuk paket transfer, memakai libsodium.
 *
 * - Isi paket dienkripsi dengan sealed box untuk kunci publik penerima. Hanya penerima yang punya kunci privat
 *   yang bisa membukanya, termasuk pengirim sekalipun.
 * - Ciphertext ditandatangani dengan Ed25519 oleh pengirim. Pesan yang ditandatangani memuat id paket,
 *   sehingga id paket juga tidak bisa diganti tanpa membatalkan tanda tangan.
 * - Semua kunci berbentuk base64 agar mudah disimpan dan dipindahkan.
 */
class KriptografiPaketService
{
    /**
     * @return array{sign_public: string, sign_secret: string, box_public: string, box_secret: string}
     */
    public function buatKunci(): array
    {
        $sign = sodium_crypto_sign_keypair();
        $box = sodium_crypto_box_keypair();

        return [
            'sign_public' => base64_encode(sodium_crypto_sign_publickey($sign)),
            'sign_secret' => base64_encode(sodium_crypto_sign_secretkey($sign)),
            'box_public' => base64_encode(sodium_crypto_box_publickey($box)),
            'box_secret' => base64_encode(sodium_crypto_box_secretkey($box)),
        ];
    }

    /**
     * @return array{ciphertext: string, signature: string}
     */
    public function segel(string $id, string $isi, string $boxPublicPenerima, string $signSecretPengirim): array
    {
        try {
            $ciphertext = sodium_crypto_box_seal($isi, $this->decode($boxPublicPenerima));
            $signature = sodium_crypto_sign_detached($id.'|'.$ciphertext, $this->decode($signSecretPengirim));
        } catch (SodiumException) {
            throw new InvalidArgumentException('Kunci tidak valid untuk mengenkripsi atau menandatangani paket.');
        }

        return [
            'ciphertext' => base64_encode($ciphertext),
            'signature' => base64_encode($signature),
        ];
    }

    /**
     * Memverifikasi tanda tangan lebih dulu, baru membuka isi paket. Paket yang tanda tangannya tidak cocok
     * tidak pernah didekripsi.
     */
    public function bukaSegel(string $id, string $ciphertextB64, string $signatureB64, string $signPublicPengirim, array $kunciPenerima): string
    {
        try {
            $ciphertext = $this->decode($ciphertextB64);
            $signature = $this->decode($signatureB64);
            $publik = $this->decode($signPublicPengirim);
        } catch (SodiumException) {
            throw new InvalidArgumentException('Format paket tidak valid.');
        }

        if (! sodium_crypto_sign_verify_detached($signature, $id.'|'.$ciphertext, $publik)) {
            throw new InvalidArgumentException('Tanda tangan paket tidak valid. Paket ditolak.');
        }

        $pasangan = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $this->decode($kunciPenerima['box_secret']),
            $this->decode($kunciPenerima['box_public'])
        );

        $isi = sodium_crypto_box_seal_open($ciphertext, $pasangan);

        if ($isi === false) {
            throw new InvalidArgumentException('Paket tidak dapat dibuka dengan kunci penerima ini.');
        }

        return $isi;
    }

    private function decode(string $base64): string
    {
        $hasil = base64_decode($base64, true);

        if ($hasil === false) {
            throw new InvalidArgumentException('Kunci bukan base64 yang valid.');
        }

        return $hasil;
    }
}
