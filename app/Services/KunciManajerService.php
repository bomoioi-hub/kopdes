<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penerbitan dan registri kunci manajer kopdes.
 *
 * Kunci diterbitkan oleh koperasi pusat. Pusat membangkitkan pasangan kunci untuk seorang manajer, lalu
 * menyerahkan kunci privatnya kepada manajer tersebut. Database nasional hanya menyimpan kunci publik.
 *
 * Konsekuensinya, kunci privat sempat dilihat oleh pusat saat penerbitan. Tanda tangan karena itu
 * membuktikan bahwa paket berasal dari kunci yang diterbitkan pusat untuk manajer tersebut, tetapi tidak
 * membuktikan secara terpisah bahwa manajer yang sebenarnya yang menandatangani.
 */
class KunciManajerService
{
    private const NATIONAL_CONNECTION = 'kopdes_national';

    public function __construct(private AccessChecker $access, private KriptografiPaketService $kripto)
    {
    }

    /**
     * Membangkitkan pasangan kunci untuk seorang manajer dan mendaftarkan kunci publiknya.
     *
     * Hanya admin koperasi induk yang memiliki izin peran.tetapkan atas organisasi target yang boleh menerbitkan.
     * Kunci privat dikembalikan sekali saja untuk diserahkan kepada manajer, dan tidak disimpan di database.
     *
     * @return array{sign_public: string, sign_secret: string, box_public: string, box_secret: string}
     */
    public function terbitkan(User $pemberi, int $targetId, string $organisasi): array
    {
        if (! $this->access->can($pemberi, 'peran.tetapkan', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak berwenang menerbitkan kunci untuk organisasi tersebut.');
        }

        $punyaPeran = DB::connection(self::NATIONAL_CONNECTION)->table('user_roles')
            ->where('user_id', $targetId)
            ->where('scope_type', 'organization')
            ->where('scope_code', $organisasi)
            ->exists();

        if (! $punyaPeran) {
            throw new InvalidArgumentException('Akun ini belum memiliki peran di organisasi tersebut.');
        }

        $kunci = $this->kripto->buatKunci();

        $this->daftarkan($targetId, $kunci['sign_public'], $kunci['box_public']);

        return $kunci;
    }

    /**
     * Penggantian manajer. Kunci manajer lama wajib sudah dikembalikan dan dicabut, sebelum kunci baru diterbitkan
     * untuk pengganti. Penggantian dicatat di manajer_serah_terima.
     *
     * @return array{sign_public: string, sign_secret: string, box_public: string, box_secret: string}
     */
    public function gantiManajer(User $pemberi, string $organisasi, int $manajerLamaId, int $penggantiId): array
    {
        if (! $this->access->can($pemberi, 'peran.tetapkan', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak berwenang melakukan penggantian manajer untuk organisasi tersebut.');
        }

        if ($manajerLamaId === $penggantiId) {
            throw new InvalidArgumentException('Pengganti tidak boleh sama dengan manajer lama.');
        }

        if ($this->ambil($manajerLamaId) === null) {
            throw new InvalidArgumentException('Manajer lama tidak memiliki kunci aktif untuk dikembalikan.');
        }

        if ($this->ambil($penggantiId) !== null) {
            throw new InvalidArgumentException('Pengganti sudah memiliki kunci aktif.');
        }

        if (! $this->punyaPeranDiOrganisasi($penggantiId, $organisasi)) {
            throw new InvalidArgumentException('Akun pengganti belum memiliki peran di organisasi tersebut.');
        }

        // Langkah 1: kunci lama dinonaktifkan dan perubahannya langsung tersimpan. Jika penerbitan kunci baru
        // gagal, kunci lama tetap nonaktif dan pusat bisa menerbitkan ulang untuk pengganti.
        $this->cabut($pemberi, $manajerLamaId, $organisasi);
        $dikembalikan = now();

        // Langkah 2: baru kunci baru diterbitkan untuk pengganti.
        $kunci = $this->terbitkan($pemberi, $penggantiId, $organisasi);

        DB::connection(self::NATIONAL_CONNECTION)->table('manajer_serah_terima')->insert([
            'organization_id' => $organisasi,
            'user_lama_id' => $manajerLamaId,
            'user_pengganti_id' => $penggantiId,
            'kunci_dikembalikan_at' => $dikembalikan,
            'kunci_diterbitkan_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $kunci;
    }

    private function punyaPeranDiOrganisasi(int $userId, string $organisasi): bool
    {
        return DB::connection(self::NATIONAL_CONNECTION)->table('user_roles')
            ->where('user_id', $userId)
            ->where('scope_type', 'organization')
            ->where('scope_code', $organisasi)
            ->exists();
    }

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
        $baris = DB::connection(self::NATIONAL_CONNECTION)->table('manager_public_keys')->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->first();

        if ($baris === null) {
            return null;
        }

        return ['sign_public' => $baris->sign_public_key, 'box_public' => $baris->box_public_key];
    }

    /**
     * Mencabut kunci manajer. Kunci yang dicabut tidak bisa dipakai lagi untuk memverifikasi paket baru.
     */
    public function cabut(User $pemberi, int $targetId, string $organisasi): void
    {
        if (! $this->access->can($pemberi, 'peran.tetapkan', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak berwenang mencabut kunci untuk organisasi tersebut.');
        }

        $jumlah = DB::connection(self::NATIONAL_CONNECTION)->table('manager_public_keys')
            ->where('user_id', $targetId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        if ($jumlah === 0) {
            throw new InvalidArgumentException('Tidak ada kunci aktif untuk akun ini.');
        }
    }

    private function periksaKunci(string $base64): void
    {
        $biner = base64_decode($base64, true);

        if ($biner === false || strlen($biner) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new InvalidArgumentException('Kunci publik harus berupa base64 dari 32 byte.');
        }
    }
}
