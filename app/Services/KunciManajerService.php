<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Carbon\Carbon;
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

        // revoked_at dikosongkan agar penerbitan ulang setelah pencabutan menghasilkan kunci yang aktif kembali.
        DB::connection(self::NATIONAL_CONNECTION)->table('manager_public_keys')->updateOrInsert(
            ['user_id' => $userId],
            [
                'sign_public_key' => $signPublic,
                'box_public_key' => $boxPublic,
                'revoked_at' => null,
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

        app(AuditService::class)->catat($pemberi->id, 'kunci.cabut', 'user', (string) $targetId, ['organisasi' => $organisasi]);
    }

    private function periksaKunci(string $base64): void
    {
        $biner = base64_decode($base64, true);

        if ($biner === false || strlen($biner) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new InvalidArgumentException('Kunci publik harus berupa base64 dari 32 byte.');
        }
    }

    /**
     * Daftar kunci aktif di satu organisasi beserta status jadwal rotasinya.
     *
     * @return array<int, array{user_id: int, nama: string, jatuh_tempo: string, hari_tersisa: int, status: string}>
     */
    public function daftarKunciAktif(string $organisasi, ?Carbon $sekarang = null): array
    {
        $sekarang ??= now();

        return DB::connection(self::NATIONAL_CONNECTION)->table('manager_public_keys as k')
            ->join('users as u', 'u.id', '=', 'k.user_id')
            ->join('user_roles as r', function ($join) use ($organisasi) {
                $join->on('r.user_id', '=', 'k.user_id')
                    ->where('r.scope_type', '=', 'organization')
                    ->where('r.scope_code', '=', $organisasi);
            })
            ->whereNull('k.revoked_at')
            ->orderBy('u.name')
            ->get(['k.user_id', 'u.name', 'k.created_at'])
            ->map(fn ($k) => $this->statusJadwal((int) $k->user_id, $k->name, (string) $k->created_at, $sekarang))
            ->all();
    }

    /**
     * Kunci di seluruh organisasi yang sudah jatuh tempo atau akan jatuh tempo dalam masa peringatan.
     *
     * @return array<int, array{user_id: int, nama: string, jatuh_tempo: string, hari_tersisa: int, status: string, organisasi: string}>
     */
    public function kunciPerluPerhatian(?Carbon $sekarang = null): array
    {
        $sekarang ??= now();

        $hasil = [];

        $organisasi = DB::connection(self::NATIONAL_CONNECTION)->table('user_roles')
            ->where('scope_type', 'organization')
            ->distinct()
            ->pluck('scope_code');

        foreach ($organisasi as $kode) {
            foreach ($this->daftarKunciAktif((string) $kode, $sekarang) as $kunci) {
                if ($kunci['status'] !== 'aman') {
                    $hasil[] = $kunci + ['organisasi' => (string) $kode];
                }
            }
        }

        return $hasil;
    }

    /**
     * Mencatat penyerahan (terbit) atau pengembalian (kembali) perangkat kunci secara fisik, lengkap dengan nomor
     * berita acara. Penyerahan hanya bisa dicatat untuk akun yang sudah memiliki kunci aktif.
     */
    public function catatPenyerahan(User $pencatat, int $userId, string $organisasi, string $jenis, string $nomorBerita, string $tanggal, ?string $catatan = null): void
    {
        if (! $this->access->can($pencatat, 'peran.tetapkan', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak berwenang mencatat penyerahan kunci untuk organisasi tersebut.');
        }

        if (! in_array($jenis, ['terbit', 'kembali'], true)) {
            throw new InvalidArgumentException('Jenis penyerahan harus terbit atau kembali.');
        }

        if (trim($nomorBerita) === '') {
            throw new InvalidArgumentException('Nomor berita acara wajib diisi.');
        }

        $punyaPeran = DB::connection(self::NATIONAL_CONNECTION)->table('user_roles')
            ->where('user_id', $userId)->where('scope_type', 'organization')->where('scope_code', $organisasi)->exists();

        if (! $punyaPeran) {
            throw new InvalidArgumentException('Akun ini belum memiliki peran di organisasi tersebut.');
        }

        if ($jenis === 'terbit' && $this->ambil($userId) === null) {
            throw new InvalidArgumentException('Penyerahan hanya bisa dicatat untuk akun yang sudah memiliki kunci aktif.');
        }

        DB::connection(self::NATIONAL_CONNECTION)->table('bukti_penyerahan_kunci')->insert([
            'user_id' => $userId,
            'organization_id' => $organisasi,
            'jenis' => $jenis,
            'nomor_berita' => trim($nomorBerita),
            'tanggal' => $tanggal,
            'catatan' => $catatan,
            'dicatat_oleh_user_id' => $pencatat->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<int, object>
     */
    public function daftarBukti(string $organisasi, int $batas = 20): array
    {
        return DB::connection(self::NATIONAL_CONNECTION)->table('bukti_penyerahan_kunci as b')
            ->join('users as u', 'u.id', '=', 'b.user_id')
            ->where('b.organization_id', $organisasi)
            ->orderByDesc('b.tanggal')
            ->orderByDesc('b.id')
            ->limit($batas)
            ->get(['b.jenis', 'b.nomor_berita', 'b.tanggal', 'b.catatan', 'u.name as nama'])
            ->all();
    }

    /**
     * @return array{user_id: int, nama: string, jatuh_tempo: string, hari_tersisa: int, status: string}
     */
    private function statusJadwal(int $userId, string $nama, string $dibuatPada, Carbon $sekarang): array
    {
        $masaBerlaku = (int) config('kopdes.kunci.masa_berlaku_hari', 365);
        $peringatan = (int) config('kopdes.kunci.peringatan_hari', 30);

        $jatuhTempo = Carbon::parse($dibuatPada)->addDays($masaBerlaku);
        $sisa = (int) $sekarang->copy()->startOfDay()->diffInDays($jatuhTempo->copy()->startOfDay(), false);

        $status = match (true) {
            $sisa < 0 => 'jatuh_tempo',
            $sisa <= $peringatan => 'akan_jatuh_tempo',
            default => 'aman',
        };

        return [
            'user_id' => $userId,
            'nama' => $nama,
            'jatuh_tempo' => $jatuhTempo->toDateString(),
            'hari_tersisa' => $sisa,
            'status' => $status,
        ];
    }
}
