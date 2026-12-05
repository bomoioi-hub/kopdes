<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Neraca dan laporan laba rugi dari jurnal di database regional.
 *
 * Aturan:
 * - Hanya pengguna dengan izin keuangan.lihat di koperasi tersebut yang bisa melihat laporan.
 * - Laporan hanya membaca jurnal. Tidak ada angka yang diketik tangan.
 * - Neraca dinyatakan seimbang hanya jika aset sama dengan kewajiban ditambah modal ditambah laba tahun berjalan.
 */
class LaporanKeuanganService
{
    public function __construct(private AccessChecker $access)
    {
    }

    /**
     * @return array{aset: array, kewajiban: array, modal: array, laba_tahun_berjalan: float,
     *     total_aset: float, total_pasiva: float, seimbang: bool}
     */
    public function neraca(User $pengguna, string $connection, string $cooperativeId, string $sampai): array
    {
        $this->periksaIzin($pengguna, $connection, $cooperativeId);

        $baris = $this->saldoAkun($connection, $cooperativeId, null, $sampai);

        $aset = $this->kelompok($baris, 'aset', normal: 'debit');
        $kewajiban = $this->kelompok($baris, 'kewajiban', normal: 'kredit');
        $modal = $this->kelompok($baris, 'modal', normal: 'kredit');

        $pendapatan = $this->totalKelompok($baris, 'pendapatan', 'kredit');
        $beban = $this->totalKelompok($baris, 'beban', 'debit');
        $labaBerjalan = round($pendapatan - $beban, 2);

        $totalAset = round(array_sum(array_column($aset, 'saldo')), 2);
        $totalPasiva = round(array_sum(array_column($kewajiban, 'saldo')) + array_sum(array_column($modal, 'saldo')) + $labaBerjalan, 2);

        return [
            'aset' => $aset,
            'kewajiban' => $kewajiban,
            'modal' => $modal,
            'laba_tahun_berjalan' => $labaBerjalan,
            'total_aset' => $totalAset,
            'total_pasiva' => $totalPasiva,
            'seimbang' => abs($totalAset - $totalPasiva) < 0.005,
        ];
    }

    /**
     * @return array{pendapatan: array, beban: array, total_pendapatan: float, total_beban: float, laba_bersih: float}
     */
    public function labaRugi(User $pengguna, string $connection, string $cooperativeId, string $dari, string $sampai): array
    {
        if ($dari > $sampai) {
            throw new InvalidArgumentException('Tanggal awal tidak boleh setelah tanggal akhir.');
        }

        $this->periksaIzin($pengguna, $connection, $cooperativeId);

        $baris = $this->saldoAkun($connection, $cooperativeId, $dari, $sampai, hanyaTransaksiBiasa: true);

        $pendapatan = $this->kelompok($baris, 'pendapatan', normal: 'kredit');
        $beban = $this->kelompok($baris, 'beban', normal: 'debit');

        $totalPendapatan = round(array_sum(array_column($pendapatan, 'saldo')), 2);
        $totalBeban = round(array_sum(array_column($beban, 'saldo')), 2);

        return [
            'pendapatan' => $pendapatan,
            'beban' => $beban,
            'total_pendapatan' => $totalPendapatan,
            'total_beban' => $totalBeban,
            'laba_bersih' => round($totalPendapatan - $totalBeban, 2),
        ];
    }

    /**
     * Saldo setiap akun dari jurnal, dengan rentang tanggal opsional.
     *
     * @return array<int, object>
     */
    private function saldoAkun(string $connection, string $cooperativeId, ?string $dari, string $sampai, bool $hanyaTransaksiBiasa = false): array
    {
        $query = DB::connection($connection)->table('accounts as a')
            ->leftJoin('journal_lines as l', 'l.account_id', '=', 'a.id')
            ->leftJoin('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('a.cooperative_id', $cooperativeId)
            ->where(function ($q) use ($sampai) {
                $q->whereNull('e.id')->orWhere('e.entry_date', '<=', $sampai);
            });

        if ($hanyaTransaksiBiasa) {
            $query->where(function ($q) {
                $q->whereNull('e.id')->orWhere('e.jenis', 'biasa');
            });
        }

        if ($dari !== null) {
            $query->where(function ($q) use ($dari) {
                $q->whereNull('e.id')->orWhere('e.entry_date', '>=', $dari);
            });
        }

        return $query
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
            ->select(
                'a.code',
                'a.name',
                'a.type',
                DB::raw('COALESCE(SUM(l.debit), 0) as total_debit'),
                DB::raw('COALESCE(SUM(l.credit), 0) as total_kredit')
            )
            ->orderBy('a.code')
            ->get()
            ->all();
    }

    /**
     * @param array<int, object> $baris
     * @return array<int, array{kode: string, nama: string, saldo: float}>
     */
    private function kelompok(array $baris, string $tipe, string $normal): array
    {
        $hasil = [];

        foreach ($baris as $b) {
            if ($b->type !== $tipe) {
                continue;
            }

            $selisih = (float) $b->total_debit - (float) $b->total_kredit;
            $saldo = $normal === 'debit' ? $selisih : -$selisih;

            $hasil[] = ['kode' => $b->code, 'nama' => $b->name, 'saldo' => round($saldo, 2)];
        }

        return $hasil;
    }

    /**
     * @param array<int, object> $baris
     */
    private function totalKelompok(array $baris, string $tipe, string $normal): float
    {
        return round(array_sum(array_column($this->kelompok($baris, $tipe, $normal), 'saldo')), 2);
    }

    private function periksaIzin(User $pengguna, string $connection, string $cooperativeId): void
    {
        $organisasi = DB::connection($connection)->table('cooperatives')->where('id', $cooperativeId)->value('organization_id');

        if ($organisasi === null) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan.');
        }

        if (! $this->access->can($pengguna, 'keuangan.lihat', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin melihat laporan keuangan koperasi ini.');
        }
    }
}
