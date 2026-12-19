<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Bagan akun dan pencatatan jurnal berpasangan ganda di database regional.
 *
 * Aturan:
 * - Setiap jurnal minimal dua baris. Setiap baris berisi debit atau kredit, tidak keduanya, dan tidak kosong.
 * - Total debit harus sama dengan total kredit.
 * - Jurnal hanya ditambahkan. Tidak ada pembaruan atau penghapusan.
 * - Jurnal dicatat oleh layanan lain (penjualan, simpanan, pengadaan) di dalam transaksi mereka sendiri,
 *   sehingga catatan keuangan dan perubahan stok atau saldo selalu terjadi bersama-sama.
 */
class JurnalService
{
    /**
     * Bagan akun standar. Kode mengikuti pengelompokan: 1 aset, 2 kewajiban, 3 modal, 4 pendapatan, 5 beban.
     */
    public const BAGAN = [
        ['1-1000', 'Kas dan Bank', 'aset'],
        ['1-2000', 'Persediaan Barang', 'aset'],
        ['2-1000', 'Utang Usaha kepada Pemasok', 'kewajiban'],
        ['2-2000', 'Simpanan Sukarela Anggota', 'kewajiban'],
        ['3-1000', 'Simpanan Pokok Anggota', 'modal'],
        ['3-2000', 'Simpanan Wajib Anggota', 'modal'],
        ['4-1000', 'Pendapatan Penjualan', 'pendapatan'],
        ['5-1000', 'Harga Pokok Penjualan', 'beban'],
        ['3-3000', 'SHU Tahun Berjalan', 'modal'],
        ['3-4000', 'Cadangan', 'modal'],
        ['2-4000', 'Utang SHU Anggota', 'kewajiban'],
        ['2-5000', 'Dana SHU Lainnya', 'kewajiban'],
    ];

    public function pastikanBagan(string $connection, string $cooperativeId): void
    {
        $db = DB::connection($connection);

        foreach (self::BAGAN as [$kode, $nama, $tipe]) {
            $db->table('accounts')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'cooperative_id' => $cooperativeId,
                'code' => $kode,
                'name' => $nama,
                'type' => $tipe,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param array<int, array{akun: string, debit?: float|int, kredit?: float|int}> $baris
     * @param string|null $tanggal tanggal jurnal (Y-m-d); kosong berarti hari ini. Dipakai jurnal penutup tahunan.
     */
    public function catat(string $connection, string $cooperativeId, string $deskripsi, ?string $referensi, array $baris, string $jenis = 'biasa', ?string $tanggal = null): string
    {
        if (count($baris) < 2) {
            throw new InvalidArgumentException('Jurnal minimal memiliki dua baris.');
        }

        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $connection, $cooperativeId, $deskripsi, $referensi, $baris, $jenis, $tanggal) {
            $this->pastikanBagan($connection, $cooperativeId);

            $totalDebit = 0.0;
            $totalKredit = 0.0;
            $terproses = [];

            foreach ($baris as $b) {
                $kode = (string) ($b['akun'] ?? '');
                $debit = round((float) ($b['debit'] ?? 0), 2);
                $kredit = round((float) ($b['kredit'] ?? 0), 2);

                if ($debit < 0 || $kredit < 0) {
                    throw new InvalidArgumentException('Debit dan kredit tidak boleh negatif.');
                }

                if (($debit > 0) === ($kredit > 0)) {
                    throw new InvalidArgumentException('Setiap baris jurnal harus berisi debit atau kredit, tepat salah satu.');
                }

                $akunId = $this->akunId($db, $cooperativeId, $kode);

                $totalDebit += $debit;
                $totalKredit += $kredit;
                $terproses[] = ['akun_id' => $akunId, 'debit' => $debit, 'credit' => $kredit];
            }

            if (abs($totalDebit - $totalKredit) >= 0.005) {
                throw new InvalidArgumentException('Jurnal tidak seimbang: total debit harus sama dengan total kredit.');
            }

            $id = (string) Str::uuid();

            $db->table('journal_entries')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'entry_date' => $tanggal ?? now()->toDateString(),
                'description' => $deskripsi,
                'reference' => $referensi,
                'jenis' => $jenis,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($terproses as $t) {
                $db->table('journal_lines')->insert([
                    'journal_entry_id' => $id,
                    'account_id' => $t['akun_id'],
                    'debit' => $t['debit'],
                    'credit' => $t['credit'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $id;
        });
    }

    private function akunId(Connection $db, string $cooperativeId, string $kode): string
    {
        $id = $db->table('accounts')
            ->where('cooperative_id', $cooperativeId)
            ->where('code', $kode)
            ->value('id');

        if ($id === null) {
            throw new InvalidArgumentException("Akun {$kode} tidak dikenal di koperasi ini.");
        }

        return (string) $id;
    }
}
