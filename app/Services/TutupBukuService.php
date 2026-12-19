<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tutup buku tahunan dan pembagian SHU di database regional.
 *
 * Aturan:
 * - Hanya koperasi induk (izin keuangan.tutup_buku) yang bisa menutup buku.
 * - Setiap tahun hanya bisa ditutup sekali. Tahun yang belum berakhir, termasuk tahun berjalan, tidak bisa ditutup.
 * - Pendapatan dan beban tahun itu dipindahkan ke SHU tahun berjalan (jurnal penutup).
 * - Jika laba positif, SHU dibagi menurut persentase di config/kopdes.php. Cadangan menerima sisanya.
 * - Bagian jasa anggota dibagi menurut proporsi saldo simpanan setiap anggota di akhir tahun.
 *   Ini pendekatan sederhana. Jasa berdasarkan transaksi belanja anggota belum bisa dihitung,
 *   karena penjualan belum mencatat anggota yang membeli.
 */
class TutupBukuService
{
    public function __construct(private AccessChecker $access, private JurnalService $jurnal)
    {
    }

    /**
     * @return array{tahun: int, laba_bersih: float, shu: array<string, float>, anggota_penerima: int}
     */
    public function tutup(User $pengguna, string $connection, string $cooperativeId, int $tahun): array
    {
        $db = DB::connection($connection);

        $hasil = $db->transaction(function () use ($db, $connection, $cooperativeId, $tahun, $pengguna) {
            $organisasi = $db->table('cooperatives')->where('id', $cooperativeId)->lockForUpdate()->value('organization_id');

            if ($organisasi === null) {
                throw new InvalidArgumentException('Koperasi tidak ditemukan.');
            }

            if (! $this->access->can($pengguna, 'keuangan.tutup_buku', 'organization', $organisasi)) {
                throw new AuthorizationException('Akun ini tidak memiliki izin menutup buku koperasi ini.');
            }

            // Tahun buku baru bisa ditutup setelah 31 Desember tahun itu lewat.
            if ($tahun >= (int) now()->year) {
                throw new InvalidArgumentException('Tahun yang belum berakhir tidak bisa ditutup.');
            }

            $sudahTutup = $db->table('fiscal_periods')
                ->where('cooperative_id', $cooperativeId)
                ->where('year', $tahun)
                ->exists();

            if ($sudahTutup) {
                throw new InvalidArgumentException("Buku tahun {$tahun} sudah ditutup.");
            }

            $awal = "{$tahun}-01-01";
            $akhir = "{$tahun}-12-31";

            $saldo = $this->saldoPendapatanBeban($db, $cooperativeId, $awal, $akhir);
            $labaBersih = round($saldo['pendapatan'] - $saldo['beban'], 2);

            $baris = [];

            foreach ($saldo['per_akun'] as $akun) {
                if ($akun['tipe'] === 'pendapatan' && $akun['saldo'] > 0.0005) {
                    $baris[] = ['akun' => $akun['kode'], 'debit' => $akun['saldo']];
                }

                if ($akun['tipe'] === 'beban' && $akun['saldo'] > 0.0005) {
                    $baris[] = ['akun' => $akun['kode'], 'kredit' => $akun['saldo']];
                }
            }

            if ($labaBersih > 0.0005) {
                $baris[] = ['akun' => '3-3000', 'kredit' => $labaBersih];
            } elseif ($labaBersih < -0.0005) {
                $baris[] = ['akun' => '3-3000', 'debit' => abs($labaBersih)];
            }

            if (count($baris) >= 2) {
                // Jurnal penutup bertanggal akhir tahun yang ditutup, walaupun penutupan dilakukan sesudahnya.
                $this->jurnal->catat($connection, $cooperativeId, "Penutupan pendapatan dan beban {$tahun}", "TUTUP:{$tahun}", $baris, 'penutup', $akhir);
            }

            $idPeriode = (string) Str::uuid();

            $db->table('fiscal_periods')->insert([
                'id' => $idPeriode,
                'cooperative_id' => $cooperativeId,
                'year' => $tahun,
                'laba_bersih' => $labaBersih,
                'shu_dibagi' => 0,
                'closed_by' => $pengguna->id,
                'closed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($labaBersih <= 0.0005) {
                return ['tahun' => $tahun, 'laba_bersih' => $labaBersih, 'shu' => [], 'anggota_penerima' => 0];
            }

            return $this->bagiShu($db, $connection, $cooperativeId, $tahun, $idPeriode, $labaBersih, $akhir, $pengguna);
        });

        app(AuditService::class)->catat($pengguna->id, 'tutup_buku', 'koperasi', $cooperativeId, [
            'tahun' => $tahun,
            'laba_bersih' => $hasil['laba_bersih'],
            'anggota_penerima' => $hasil['anggota_penerima'],
        ]);

        return $hasil;
    }

    /**
     * @return array{tahun: int, laba_bersih: float, shu: array<string, float>, anggota_penerima: int}
     */
    private function bagiShu($db, string $connection, string $cooperativeId, int $tahun, string $idPeriode, float $shu, string $akhir, User $pengguna): array
    {
        $persen = config('kopdes.shu.persen');
        $jumlahPersen = array_sum($persen);

        if ($jumlahPersen > 100) {
            throw new InvalidArgumentException('Persentase pembagian SHU melebihi 100.');
        }

        $pembagian = [];

        foreach ($persen as $kategori => $p) {
            $pembagian[$kategori] = round($shu * $p / 100, 2);
        }

        // Cadangan menerima seluruh sisa, supaya total pembagian selalu sama dengan SHU.
        $pembagian['cadangan'] = round($shu - array_sum($pembagian), 2);

        foreach ($pembagian as $kategori => $jumlah) {
            $db->table('shu_allocations')->insert([
                'fiscal_period_id' => $idPeriode,
                'kategori' => $kategori,
                'jumlah' => $jumlah,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Jasa anggota dibagi menurut saldo simpanan setiap anggota sampai akhir tahun.
        $saldoAnggota = $db->table('members as m')
            ->leftJoin('savings_transactions as s', function ($j) use ($akhir) {
                $j->on('s.member_id', '=', 'm.id')->where('s.created_at', '<=', $akhir.' 23:59:59');
            })
            ->where('m.cooperative_id', $cooperativeId)
            ->groupBy('m.id')
            ->select('m.id', DB::raw('COALESCE(SUM(s.amount), 0) as saldo'))
            ->get()
            ->filter(fn ($m) => (float) $m->saldo > 0.0005)
            ->values();

        $totalSimpanan = (float) $saldoAnggota->sum('saldo');
        $jasa = $pembagian['jasa_anggota'];
        $dibagi = 0.0;

        if ($totalSimpanan > 0.0005) {
            $terakhir = $saldoAnggota->count() - 1;

            foreach ($saldoAnggota as $i => $m) {
                // Anggota terakhir menerima sisa pembulatan, sehingga jumlah bagian tepat sama dengan jasa anggota.
                $bagian = $i === $terakhir
                    ? round($jasa - $dibagi, 2)
                    : round($jasa * (float) $m->saldo / $totalSimpanan, 2);

                $dibagi += $bagian;

                $db->table('member_shu')->insert([
                    'fiscal_period_id' => $idPeriode,
                    'member_id' => $m->id,
                    'jumlah' => $bagian,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Jurnal pembagian: SHU tahun berjalan berpindah ke cadangan, utang SHU anggota, dan dana lainnya.
        $baris = [['akun' => '3-3000', 'debit' => $shu]];

        foreach (['cadangan' => '3-4000', 'jasa_anggota' => '2-4000'] as $kategori => $akun) {
            if ($pembagian[$kategori] > 0.0005) {
                $baris[] = ['akun' => $akun, 'kredit' => $pembagian[$kategori]];
            }
        }

        $lainnya = round(array_sum($pembagian) - $pembagian['cadangan'] - $pembagian['jasa_anggota'], 2);

        if ($lainnya > 0.0005) {
            $baris[] = ['akun' => '2-5000', 'kredit' => $lainnya];
        }

        $this->jurnal->catat($connection, $cooperativeId, "Pembagian SHU {$tahun}", "SHU:{$tahun}", $baris, 'pembagian', $akhir);

        $db->table('fiscal_periods')
            ->where('id', $idPeriode)
            ->update(['shu_dibagi' => $shu, 'updated_at' => now()]);

        return [
            'tahun' => $tahun,
            'laba_bersih' => $shu,
            'shu' => $pembagian,
            'anggota_penerima' => $saldoAnggota->count(),
        ];
    }

    /**
     * @return array{pendapatan: float, beban: float, per_akun: array<int, array{kode: string, tipe: string, saldo: float}>}
     */
    private function saldoPendapatanBeban($db, string $cooperativeId, string $awal, string $akhir): array
    {
        $baris = $db->table('accounts as a')
            ->join('journal_lines as l', 'l.account_id', '=', 'a.id')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('a.cooperative_id', $cooperativeId)
            ->whereIn('a.type', ['pendapatan', 'beban'])
            ->where('e.jenis', 'biasa')
            ->whereBetween('e.entry_date', [$awal, $akhir])
            ->groupBy('a.code', 'a.type')
            ->select('a.code', 'a.type', DB::raw('SUM(l.debit) as total_debit'), DB::raw('SUM(l.credit) as total_kredit'))
            ->orderBy('a.code')
            ->get();

        $perAkun = [];
        $pendapatan = 0.0;
        $beban = 0.0;

        foreach ($baris as $b) {
            $saldo = $b->type === 'pendapatan'
                ? (float) $b->total_kredit - (float) $b->total_debit
                : (float) $b->total_debit - (float) $b->total_kredit;

            $perAkun[] = ['kode' => $b->code, 'tipe' => $b->type, 'saldo' => round($saldo, 2)];

            if ($b->type === 'pendapatan') {
                $pendapatan += $saldo;
            } else {
                $beban += $saldo;
            }
        }

        return ['pendapatan' => round($pendapatan, 2), 'beban' => round($beban, 2), 'per_akun' => $perAkun];
    }
}
