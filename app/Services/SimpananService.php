<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Buku besar simpanan anggota di database regional.
 *
 * Aturan:
 * - Setoran dan penarikan dicatat oleh admin unit (izin simpanan.catat) untuk anggota di unit tersebut.
 * - Saldo tidak boleh negatif untuk setiap jenis simpanan.
 * - Simpanan pokok tidak bisa ditarik selama anggota masih terdaftar. Hanya bisa ditarik lewat proses keluar anggota,
 *   yang belum dibangun pada tahap ini.
 * - Koperasi induk hanya melihat ringkasan (izin keuangan.lihat), tidak mencatat transaksi.
 * - Setiap transaksi dikunci per anggota, sehingga dua penarikan bersamaan tidak bisa sama-sama mengambil saldo yang sama.
 */
class SimpananService
{
    private const JENIS_TERTULIS = ['simpanan_pokok', 'simpanan_wajib', 'simpanan_sukarela'];

    /** Akun jurnal untuk setiap jenis simpanan. Simpanan sukarela dicatat sebagai kewajiban, karena bisa ditarik kapan saja. */
    private const AKUN = [
        'simpanan_pokok' => '3-1000',
        'simpanan_wajib' => '3-2000',
        'simpanan_sukarela' => '2-2000',
    ];

    public function __construct(private AnggotaService $anggota, private AccessChecker $access, private JurnalService $jurnal)
    {
    }

    public function catat(User $pengguna, string $connection, string $cooperativeId, string $anggotaId, string $jenis, string $arah, float $jumlah, ?string $referensi = null): string
    {
        if (! in_array($jenis, self::JENIS_TERTULIS, true)) {
            throw new InvalidArgumentException("Jenis simpanan tidak dikenal: {$jenis}");
        }

        if (! in_array($arah, ['setoran', 'penarikan'], true)) {
            throw new InvalidArgumentException('Arah transaksi harus setoran atau penarikan.');
        }

        if ($jumlah <= 0) {
            throw new InvalidArgumentException('Jumlah simpanan harus lebih dari nol.');
        }

        if ($arah === 'penarikan' && $jenis === 'simpanan_pokok') {
            throw new InvalidArgumentException('Simpanan pokok tidak bisa ditarik selama anggota masih terdaftar.');
        }

        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $connection, $cooperativeId, $anggotaId, $jenis, $arah, $jumlah, $referensi, $pengguna) {
            $anggota = $this->anggota->kunciAnggota($db, $cooperativeId, $anggotaId);
            $this->anggota->periksaIzin($pengguna, $db, $anggota);

            if ($anggota->status !== 'aktif') {
                throw new InvalidArgumentException('Anggota ini nonaktif dan tidak bisa menerima transaksi simpanan.');
            }

            $nilai = $arah === 'setoran' ? $jumlah : -$jumlah;

            if ($nilai < 0 && $this->saldoDari($db, $anggotaId, $jenis) + $nilai < 0) {
                throw new InvalidArgumentException('Saldo simpanan tidak cukup untuk penarikan ini.');
            }

            $id = (string) Str::uuid();

            $db->table('savings_transactions')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'member_id' => $anggotaId,
                'jenis' => $jenis,
                'amount' => round($nilai, 2),
                'reference' => $referensi,
                'created_by' => $pengguna->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Setoran menambah kas dan kewajiban/modal anggota. Penarikan membalik keduanya.
            $akunSimpanan = self::AKUN[$jenis];
            $baris = $nilai > 0
                ? [['akun' => '1-1000', 'debit' => $jumlah], ['akun' => $akunSimpanan, 'kredit' => $jumlah]]
                : [['akun' => $akunSimpanan, 'debit' => $jumlah], ['akun' => '1-1000', 'kredit' => $jumlah]];

            $this->jurnal->catat($connection, $cooperativeId, "Simpanan {$jenis} ({$arah})", "SIMPANAN:{$id}", $baris);

            return $id;
        });
    }

    /**
     * Saldo satu anggota, untuk satu jenis simpanan atau seluruhnya jika jenis tidak diisi.
     */
    public function saldo(string $connection, string $anggotaId, ?string $jenis = null): float
    {
        return $this->saldoDari(DB::connection($connection), $anggotaId, $jenis);
    }

    /**
     * Ringkasan simpanan seluruh koperasi, untuk dilihat koperasi induk. Tidak mengubah apa pun.
     *
     * @return array{anggota_aktif: int, per_jenis: array<string, float>, total: float}
     */
    public function ringkasan(User $pengguna, string $connection, string $cooperativeId): array
    {
        $db = DB::connection($connection);

        $organisasi = $db->table('cooperatives')->where('id', $cooperativeId)->value('organization_id');

        if ($organisasi === null) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan.');
        }

        if (! $this->access->can($pengguna, 'keuangan.lihat', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin melihat keuangan koperasi ini.');
        }

        $perJenis = [];

        foreach (self::JENIS_TERTULIS as $jenis) {
            $perJenis[$jenis] = (float) $db->table('savings_transactions')
                ->where('cooperative_id', $cooperativeId)
                ->where('jenis', $jenis)
                ->sum('amount');
        }

        return [
            'anggota_aktif' => (int) $db->table('members')
                ->where('cooperative_id', $cooperativeId)
                ->where('status', 'aktif')
                ->count(),
            'per_jenis' => $perJenis,
            'total' => array_sum($perJenis),
        ];
    }

    private function saldoDari(Connection $db, string $anggotaId, ?string $jenis): float
    {
        $query = $db->table('savings_transactions')->where('member_id', $anggotaId);

        if ($jenis !== null) {
            $query->where('jenis', $jenis);
        }

        return (float) $query->sum('amount');
    }
}
