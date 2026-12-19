<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Mencatat pergerakan stok, batch, dan saldonya di satu database regional.
 *
 * Aturan:
 * - Satu-satunya cara mengubah stok adalah dengan mencatat pergerakan (stock_movements).
 * - Saldo dihitung dari jumlah semua pergerakan. Saldo tidak boleh negatif, baik per gudang,
 *   per batch, maupun untuk stok tanpa batch.
 * - Setiap batch punya tanggal kedaluwarsa (opsional). Penjualan memakai batch yang paling cepat
 *   kedaluwarsa lebih dulu (FEFO), dan batch yang sudah lewat tanggalnya tidak dijual.
 * - Pencatatan dikunci per gudang, sehingga dua transaksi bersamaan tidak bisa
 *   sama-sama mengambil stok yang sama.
 */
class StockService
{
    private const TIPE = ['masuk', 'keluar', 'koreksi'];

    /**
     * @param float $jumlah positif untuk barang masuk, negatif untuk barang keluar
     */
    public function catat(string $connection, string $cooperativeId, string $warehouseId, string $productId, float $jumlah, string $tipe, ?string $referensi = null, ?string $batchId = null): string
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

        return $db->transaction(function () use ($db, $cooperativeId, $warehouseId, $productId, $jumlah, $tipe, $referensi, $batchId) {
            // Kunci baris gudang supaya pencatatan lain di gudang yang sama menunggu.
            $this->kunciGudang($db, $cooperativeId, $warehouseId);

            if ($batchId !== null) {
                $this->pastikanBatch($db, $cooperativeId, $warehouseId, $productId, $batchId);

                if ($this->saldoBatchDari($db, $batchId) + $jumlah < 0) {
                    throw new InvalidArgumentException('Stok batch tidak cukup untuk pergerakan ini.');
                }
            } elseif ($jumlah < 0 && $this->saldoTanpaBatchDari($db, $warehouseId, $productId) + $jumlah < 0) {
                throw new InvalidArgumentException('Stok tanpa batch tidak cukup untuk pergerakan ini.');
            }

            if ($this->saldoDari($db, $warehouseId, $productId) + $jumlah < 0) {
                throw new InvalidArgumentException('Stok tidak cukup untuk pergerakan ini.');
            }

            $id = (string) Str::uuid();

            $db->table('stock_movements')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'batch_id' => $batchId,
                'quantity' => $jumlah,
                'movement_type' => $tipe,
                'reference' => $referensi,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });
    }

    /**
     * Membuat batch baru untuk sebuah produk di gudang. Tanggal kedaluwarsa boleh kosong.
     */
    public function buatBatch(string $connection, string $cooperativeId, string $warehouseId, string $productId, string $kode, ?string $kedaluwarsa = null): string
    {
        $kode = trim($kode);

        if ($kode === '') {
            throw new InvalidArgumentException('Kode batch wajib diisi.');
        }

        if ($kedaluwarsa !== null && strtotime($kedaluwarsa) === false) {
            throw new InvalidArgumentException('Tanggal kedaluwarsa tidak valid.');
        }

        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $cooperativeId, $warehouseId, $productId, $kode, $kedaluwarsa) {
            $this->kunciGudang($db, $cooperativeId, $warehouseId);

            $produkMilikKoperasi = $db->table('products')
                ->where('id', $productId)
                ->where('cooperative_id', $cooperativeId)
                ->exists();

            if (! $produkMilikKoperasi) {
                throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
            }

            $sudahAda = $db->table('stock_batches')
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->where('batch_code', $kode)
                ->exists();

            if ($sudahAda) {
                throw new InvalidArgumentException("Kode batch {$kode} sudah ada untuk produk ini di gudang tersebut.");
            }

            $id = (string) Str::uuid();

            $db->table('stock_batches')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'batch_code' => $kode,
                'expiry_date' => $kedaluwarsa,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });
    }

    /**
     * Memilih batch untuk sejumlah barang keluar secara FEFO: batch yang paling cepat kedaluwarsa lebih dulu.
     * Batch yang sudah lewat tanggalnya dilewati. Sisanya diambil dari stok tanpa batch.
     *
     * Dipanggil dari dalam transaksi pemanggil. Gudang dikunci di sini supaya alokasi tidak tumpang tindih.
     *
     * @return array<int, array{batch_id: ?string, quantity: float}>
     */
    public function alokasiFefo(string $connection, string $cooperativeId, string $warehouseId, string $productId, float $jumlah): array
    {
        $db = DB::connection($connection);

        $this->kunciGudang($db, $cooperativeId, $warehouseId);

        $hari = now()->toDateString();
        $sisa = $jumlah;
        $alokasi = [];

        $batches = $db->table('stock_batches')
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where(function ($q) use ($hari) {
                $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $hari);
            })
            ->orderByRaw('expiry_date IS NULL')
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->get();

        foreach ($batches as $batch) {
            if ($sisa <= 0.0005) {
                break;
            }

            $tersedia = $this->saldoBatchDari($db, $batch->id);

            if ($tersedia <= 0.0005) {
                continue;
            }

            $ambil = min($tersedia, $sisa);
            $alokasi[] = ['batch_id' => $batch->id, 'quantity' => $ambil];
            $sisa -= $ambil;
        }

        if ($sisa > 0.0005) {
            $tanpaBatch = $this->saldoTanpaBatchDari($db, $warehouseId, $productId);

            if ($tanpaBatch + 0.0005 < $sisa) {
                throw new InvalidArgumentException('Stok tidak cukup untuk pergerakan ini.');
            }

            $alokasi[] = ['batch_id' => null, 'quantity' => $sisa];
        }

        return $alokasi;
    }

    /**
     * Mengembalikan batch yang sudah ada di gudang dengan kode dan tanggal yang sama, atau membuatnya jika belum ada.
     * Dipakai saat barang berpindah gudang, supaya tanggal kedaluwarsanya ikut terbawa.
     */
    public function batchUntuk(string $connection, string $cooperativeId, string $warehouseId, string $productId, string $kode, ?string $kedaluwarsa): string
    {
        $db = DB::connection($connection);

        $ada = $db->table('stock_batches')
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('batch_code', $kode)
            ->first();

        if ($ada === null) {
            return $this->buatBatch($connection, $cooperativeId, $warehouseId, $productId, $kode, $kedaluwarsa);
        }

        if ($ada->expiry_date !== $kedaluwarsa) {
            throw new InvalidArgumentException("Batch {$kode} sudah ada dengan tanggal kedaluwarsa yang berbeda.");
        }

        return $ada->id;
    }

    public function saldo(string $connection, string $warehouseId, string $productId): float
    {
        return $this->saldoDari(DB::connection($connection), $warehouseId, $productId);
    }

    public function saldoBatch(string $connection, string $batchId): float
    {
        return $this->saldoBatchDari(DB::connection($connection), $batchId);
    }

    public function saldoTanpaBatch(string $connection, string $warehouseId, string $productId): float
    {
        return $this->saldoTanpaBatchDari(DB::connection($connection), $warehouseId, $productId);
    }

    private function kunciGudang(Connection $db, string $cooperativeId, string $warehouseId): void
    {
        $gudang = $db->table('warehouses')
            ->where('id', $warehouseId)
            ->where('cooperative_id', $cooperativeId)
            ->lockForUpdate()
            ->first();

        if ($gudang === null) {
            throw new InvalidArgumentException('Gudang tidak ditemukan di koperasi ini.');
        }
    }

    private function pastikanBatch(Connection $db, string $cooperativeId, string $warehouseId, string $productId, string $batchId): void
    {
        $cocok = $db->table('stock_batches')
            ->where('id', $batchId)
            ->where('cooperative_id', $cooperativeId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->exists();

        if (! $cocok) {
            throw new InvalidArgumentException('Batch tidak sesuai dengan gudang atau produknya.');
        }
    }

    private function saldoDari(Connection $db, string $warehouseId, string $productId): float
    {
        return (float) $db->table('stock_movements')
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->sum('quantity');
    }

    private function saldoBatchDari(Connection $db, string $batchId): float
    {
        return (float) $db->table('stock_movements')
            ->where('batch_id', $batchId)
            ->sum('quantity');
    }

    private function saldoTanpaBatchDari(Connection $db, string $warehouseId, string $productId): float
    {
        return (float) $db->table('stock_movements')
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->whereNull('batch_id')
            ->sum('quantity');
    }
}
