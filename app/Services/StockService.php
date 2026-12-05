<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Mencatat pergerakan stok dan menghitung saldonya di satu database regional.
 *
 * Aturan:
 * - Satu-satunya cara mengubah stok adalah dengan mencatat pergerakan (stock_movements).
 * - Saldo dihitung dari jumlah semua pergerakan. Saldo tidak boleh negatif.
 * - Pencatatan dikunci per gudang, sehingga dua transaksi bersamaan tidak bisa
 *   sama-sama mengambil stok yang sama.
 */
class StockService
{
    private const TIPE = ['masuk', 'keluar', 'koreksi'];

    /**
     * @param float $jumlah positif untuk barang masuk, negatif untuk barang keluar
     */
    public function catat(string $connection, string $cooperativeId, string $warehouseId, string $productId, float $jumlah, string $tipe, ?string $referensi = null): string
    {
        if (! in_array($tipe, self::TIPE, true)) {
            throw new InvalidArgumentException("Tipe pergerakan tidak dikenal: {$tipe}");
        }

        if ($jumlah == 0.0) {
            throw new InvalidArgumentException('Jumlah pergerakan tidak boleh nol.');
        }

        if ($tipe === 'masuk' && $jumlah < 0) {
            throw new InvalidArgumentException('Barang masuk harus berjumlah positif.');
        }

        if ($tipe === 'keluar' && $jumlah > 0) {
            throw new InvalidArgumentException('Barang keluar harus berjumlah negatif.');
        }

        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $cooperativeId, $warehouseId, $productId, $jumlah, $tipe, $referensi) {
            // Kunci baris gudang supaya pencatatan lain di gudang yang sama menunggu.
            $gudang = $db->table('warehouses')
                ->where('id', $warehouseId)
                ->where('cooperative_id', $cooperativeId)
                ->lockForUpdate()
                ->first();

            if ($gudang === null) {
                throw new InvalidArgumentException('Gudang tidak ditemukan di koperasi ini.');
            }

            $saldo = $this->saldoDari($db, $warehouseId, $productId);

            if ($saldo + $jumlah < 0) {
                throw new InvalidArgumentException('Stok tidak cukup untuk pergerakan ini.');
            }

            $id = (string) Str::uuid();

            $db->table('stock_movements')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'quantity' => $jumlah,
                'movement_type' => $tipe,
                'reference' => $referensi,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });
    }

    public function saldo(string $connection, string $warehouseId, string $productId): float
    {
        return $this->saldoDari(DB::connection($connection), $warehouseId, $productId);
    }

    private function saldoDari(\Illuminate\Database\Connection $db, string $warehouseId, string $productId): float
    {
        return (float) $db->table('stock_movements')
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->sum('quantity');
    }
}
