<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pembatalan dan retur penjualan di database regional.
 *
 * Aturan:
 * - Pembatalan seluruh transaksi hanya boleh dilakukan oleh admin koperasi induk (izin penjualan.batalkan).
 *   Kasir tidak bisa membatalkan penjualannya sendiri.
 * - Retur sebagian dilakukan oleh admin unit (izin penjualan.retur) dan wajib mencantumkan alasan.
 * - Jumlah yang dikembalikan per baris tidak boleh melebihi jumlah yang masih tersisa setelah retur sebelumnya.
 * - Stok yang kembali dicatat lewat StockService sebagai barang masuk, di dalam transaksi yang sama.
 * - Penjualan tidak pernah dihapus. Setiap koreksi menjadi baris baru di sale_returns sebagai jejak audit.
 */
class SaleReturnService
{
    public function __construct(private AccessChecker $access, private StockService $stok, private JurnalService $jurnal)
    {
    }

    /**
     * Membatalkan seluruh sisa barang pada sebuah penjualan.
     */
    public function batalkan(User $pembatal, string $connection, string $cooperativeId, string $saleId, string $alasan): string
    {
        $db = DB::connection($connection);
        $alasan = $this->alasanWajib($alasan);

        return $db->transaction(function () use ($db, $connection, $cooperativeId, $saleId, $pembatal, $alasan) {
            $penjualan = $this->kunciPenjualan($db, $cooperativeId, $saleId);
            $this->periksaIzin($pembatal, $db, $penjualan, 'penjualan.batalkan');

            if ($penjualan->status === 'dibatalkan') {
                throw new InvalidArgumentException('Penjualan ini sudah dibatalkan atau sudah dikembalikan seluruhnya.');
            }

            $barang = [];

            foreach ($this->ambilBaris($db, $saleId) as $idBaris => $baris) {
                if ($baris['sisa'] > 0) {
                    $barang[$idBaris] = $baris['sisa'];
                }
            }

            return $this->catatRetur($db, $connection, $cooperativeId, $penjualan, $pembatal, 'pembatalan', $barang, $alasan);
        });
    }

    /**
     * Mengembalikan sebagian barang dari sebuah penjualan.
     *
     * @param array<int, float|int> $barang peta id baris penjualan => jumlah yang dikembalikan
     */
    public function retur(User $kasir, string $connection, string $cooperativeId, string $saleId, array $barang, string $alasan): string
    {
        $db = DB::connection($connection);
        $alasan = $this->alasanWajib($alasan);

        return $db->transaction(function () use ($db, $connection, $cooperativeId, $saleId, $kasir, $barang, $alasan) {
            $penjualan = $this->kunciPenjualan($db, $cooperativeId, $saleId);
            $this->periksaIzin($kasir, $db, $penjualan, 'penjualan.retur');

            if ($penjualan->status === 'dibatalkan') {
                throw new InvalidArgumentException('Penjualan yang sudah dibatalkan atau dikembalikan seluruhnya tidak bisa diretur lagi.');
            }

            if ($barang === []) {
                throw new InvalidArgumentException('Daftar barang yang diretur kosong.');
            }

            return $this->catatRetur($db, $connection, $cooperativeId, $penjualan, $kasir, 'retur', $barang, $alasan);
        });
    }

    /**
     * Inti pencatatan. Dipanggil dari dalam transaksi yang sudah mengunci baris penjualan.
     *
     * @param array<int, float|int> $barang
     */
    private function catatRetur(Connection $db, string $connection, string $cooperativeId, object $penjualan, User $pemroses, string $tipe, array $barang, string $alasan): string
    {
        if ($penjualan->warehouse_id === null) {
            throw new InvalidArgumentException('Penjualan ini tidak memiliki gudang tercatat, sehingga stoknya tidak bisa dikembalikan.');
        }

        $baris = $this->ambilBaris($db, $penjualan->id);
        $rasio = (float) $penjualan->subtotal > 0 ? (float) $penjualan->total / (float) $penjualan->subtotal : 1.0;

        $rincian = [];

        foreach ($barang as $idBaris => $jumlah) {
            $jumlah = (float) $jumlah;

            if (! isset($baris[$idBaris])) {
                throw new InvalidArgumentException('Baris barang tidak termasuk dalam penjualan ini.');
            }

            if ($jumlah <= 0) {
                throw new InvalidArgumentException('Jumlah retur harus lebih dari nol.');
            }

            $info = $baris[$idBaris];

            if ($jumlah > $info['sisa'] + 0.0005) {
                throw new InvalidArgumentException("Jumlah retur melebihi sisa yang bisa dikembalikan (sisa: {$info['sisa']}).");
            }

            $rincian[] = [
                'sale_item_id' => $idBaris,
                'product_id' => $info['product_id'],
                'quantity' => $jumlah,
                'refund_amount' => round($jumlah * (float) $info['unit_price'] * $rasio, 2),
                'hpp_balik' => round($jumlah * (float) $info['unit_cost'], 2),
            ];
        }

        if ($tipe === 'pembatalan') {
            // Pembatalan mengembalikan sisa uang, bukan hitungan ulang, agar tidak ada selisih pembulatan.
            $sudahDikembalikan = (float) $db->table('sale_returns')->where('sale_id', $penjualan->id)->sum('total_refund');
            $targetRefund = round((float) $penjualan->total - $sudahDikembalikan, 2);
            $selisih = round($targetRefund - array_sum(array_column($rincian, 'refund_amount')), 2);

            if ($rincian !== [] && $selisih !== 0.0) {
                $indeksTerakhir = array_key_last($rincian);
                $rincian[$indeksTerakhir]['refund_amount'] = round($rincian[$indeksTerakhir]['refund_amount'] + $selisih, 2);
            }
        }

        $totalRefund = round(array_sum(array_column($rincian, 'refund_amount')), 2);
        $idRetur = (string) Str::uuid();

        $db->table('sale_returns')->insert([
            'id' => $idRetur,
            'cooperative_id' => $cooperativeId,
            'sale_id' => $penjualan->id,
            'type' => $tipe,
            'reason' => $alasan,
            'processed_by' => $pemroses->id,
            'total_refund' => $totalRefund,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($rincian as $r) {
            $db->table('sale_return_items')->insert([
                'sale_return_id' => $idRetur,
                'sale_item_id' => $r['sale_item_id'],
                'quantity' => $r['quantity'],
                'refund_amount' => $r['refund_amount'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->stok->catat($connection, $cooperativeId, $penjualan->warehouse_id, $r['product_id'], $r['quantity'], 'masuk', "RETUR:{$idRetur}");
        }

        // Jurnal pembalik: pendapatan dan kas berkurang sebesar uang yang dikembalikan,
        // dan barang yang kembali ke stok dikembalikan ke persediaan dengan HPP-nya.
        $hppBalik = round(array_sum(array_column($rincian, 'hpp_balik')), 2);
        $barangJurnal = [];

        if ($totalRefund > 0) {
            $barangJurnal[] = ['akun' => '4-1000', 'debit' => $totalRefund];
            $barangJurnal[] = ['akun' => '1-1000', 'kredit' => $totalRefund];
        }

        if ($hppBalik > 0) {
            $barangJurnal[] = ['akun' => '1-2000', 'debit' => $hppBalik];
            $barangJurnal[] = ['akun' => '5-1000', 'kredit' => $hppBalik];
        }

        if ($barangJurnal !== []) {
            $this->jurnal->catat($connection, $cooperativeId, 'Retur penjualan', "RETUR:{$idRetur}", $barangJurnal);
        }

        $sisaSetelah = 0.0;

        foreach ($baris as $idBaris => $info) {
            $dikembalikanSekarang = 0.0;

            foreach ($rincian as $r) {
                if ($r['sale_item_id'] === $idBaris) {
                    $dikembalikanSekarang += $r['quantity'];
                }
            }

            $sisaSetelah += $info['sisa'] - $dikembalikanSekarang;
        }

        $db->table('sales')
            ->where('id', $penjualan->id)
            ->update([
                'status' => $sisaSetelah > 0.0005 ? 'retur_sebagian' : 'dibatalkan',
                'updated_at' => now(),
            ]);

        return $idRetur;
    }

    /**
     * @return array<int, array{product_id: string, unit_price: string, sisa: float}>
     */
    private function ambilBaris(Connection $db, string $saleId): array
    {
        $hasil = [];

        $items = $db->table('sale_items')
            ->where('sale_id', $saleId)
            ->orderBy('id')
            ->get();

        foreach ($items as $item) {
            $sudahDiretur = (float) $db->table('sale_return_items')
                ->where('sale_item_id', $item->id)
                ->sum('quantity');

            $hasil[(int) $item->id] = [
                'product_id' => $item->product_id,
                'unit_price' => (string) $item->unit_price,
                'unit_cost' => (string) $item->unit_cost,
                'sisa' => round((float) $item->quantity - $sudahDiretur, 3),
            ];
        }

        return $hasil;
    }

    private function kunciPenjualan(Connection $db, string $cooperativeId, string $saleId): object
    {
        $penjualan = $db->table('sales')
            ->where('id', $saleId)
            ->where('cooperative_id', $cooperativeId)
            ->lockForUpdate()
            ->first();

        if ($penjualan === null) {
            throw new InvalidArgumentException('Penjualan tidak ditemukan di koperasi ini.');
        }

        return $penjualan;
    }

    private function periksaIzin(User $pengguna, Connection $db, object $penjualan, string $izin): void
    {
        $organisasiUnit = $db->table('cooperative_units')
            ->where('id', $penjualan->cooperative_unit_id)
            ->value('organization_id');

        if (! $this->access->can($pengguna, $izin, 'organization', $organisasiUnit)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin untuk tindakan ini pada unit tersebut.');
        }
    }

    private function alasanWajib(string $alasan): string
    {
        $bersih = trim($alasan);

        if ($bersih === '') {
            throw new InvalidArgumentException('Alasan pembatalan atau retur wajib diisi.');
        }

        return Str::limit($bersih, 255, '');
    }
}
