<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Stok opname: penghitungan fisik barang di gudang unit, dibandingkan dengan saldo sistem.
 *
 * Aturan:
 * - Opname hanya untuk gudang unit. Gudang koperasi induk tidak bisa diubah stoknya oleh induk.
 * - Hanya pengguna dengan izin stok.opname di unit tersebut yang bisa memulai dan menyelesaikan opname.
 * - Selama opname berstatus draft, hasil hitungan boleh diubah.
 * - Saat diselesaikan, setiap selisih dicatat sebagai pergerakan koreksi terhadap saldo terkini,
 *   bukan terhadap saldo saat opname dimulai. Dengan begitu penjualan yang terjadi di tengah jalan tidak tertimpa.
 * - Opname yang sudah selesai tidak bisa diubah lagi.
 */
class StockOpnameService
{
    public function __construct(private AccessChecker $access, private StockService $stok)
    {
    }

    /**
     * Memulai opname: mengambil foto saldo sistem untuk setiap kombinasi produk dan batch yang pernah bergerak di gudang.
     */
    public function mulai(User $pengguna, string $connection, string $cooperativeId, string $warehouseId): string
    {
        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $connection, $cooperativeId, $warehouseId, $pengguna) {
            $gudang = $this->kunciGudangUnit($db, $cooperativeId, $warehouseId);
            $this->periksaIzin($pengguna, $db, $gudang);

            $sedangBerjalan = $db->table('stock_opnames')
                ->where('warehouse_id', $warehouseId)
                ->where('status', 'draft')
                ->exists();

            if ($sedangBerjalan) {
                throw new InvalidArgumentException('Masih ada opname yang belum selesai di gudang ini.');
            }

            $id = (string) Str::uuid();

            $db->table('stock_opnames')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'warehouse_id' => $warehouseId,
                'status' => 'draft',
                'created_by' => $pengguna->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $kombinasi = $db->table('stock_movements')
                ->where('warehouse_id', $warehouseId)
                ->select('product_id', 'batch_id')
                ->distinct()
                ->get();

            foreach ($kombinasi as $k) {
                $db->table('stock_opname_items')->insert([
                    'stock_opname_id' => $id,
                    'product_id' => $k->product_id,
                    'batch_id' => $k->batch_id,
                    'system_quantity' => $this->saldoKombinasi($db, $warehouseId, $k->product_id, $k->batch_id),
                    'counted_quantity' => null,
                    'difference' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $id;
        });
    }

    /**
     * Mencatat hasil hitungan fisik untuk satu produk (dan batch, jika ada) pada opname yang masih draft.
     */
    public function catatHitungan(User $pengguna, string $connection, string $cooperativeId, string $opnameId, string $productId, ?string $batchId, float $dihitung): void
    {
        if ($dihitung < 0) {
            throw new InvalidArgumentException('Jumlah hitungan tidak boleh negatif.');
        }

        $db = DB::connection($connection);

        $db->transaction(function () use ($db, $cooperativeId, $opnameId, $productId, $batchId, $dihitung, $pengguna) {
            $opname = $this->kunciOpnameDraft($db, $cooperativeId, $opnameId);
            $gudang = $this->kunciGudangUnit($db, $cooperativeId, $opname->warehouse_id);
            $this->periksaIzin($pengguna, $db, $gudang);

            $produkMilikKoperasi = $db->table('products')
                ->where('id', $productId)
                ->where('cooperative_id', $cooperativeId)
                ->exists();

            if (! $produkMilikKoperasi) {
                throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
            }

            if ($batchId !== null) {
                $batchCocok = $db->table('stock_batches')
                    ->where('id', $batchId)
                    ->where('warehouse_id', $opname->warehouse_id)
                    ->where('product_id', $productId)
                    ->exists();

                if (! $batchCocok) {
                    throw new InvalidArgumentException('Batch tidak sesuai dengan gudang atau produknya.');
                }
            }

            $sistem = $this->saldoKombinasi($db, $opname->warehouse_id, $productId, $batchId);

            $item = $this->cariItem($db, $opnameId, $productId, $batchId);

            if ($item === null) {
                $db->table('stock_opname_items')->insert([
                    'stock_opname_id' => $opnameId,
                    'product_id' => $productId,
                    'batch_id' => $batchId,
                    'system_quantity' => $sistem,
                    'counted_quantity' => $dihitung,
                    'difference' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $db->table('stock_opname_items')
                    ->where('id', $item->id)
                    ->update(['counted_quantity' => $dihitung, 'system_quantity' => $sistem, 'updated_at' => now()]);
            }
        });
    }

    /**
     * Menyelesaikan opname: membandingkan hitungan dengan saldo terkini dan mencatat selisihnya sebagai koreksi.
     */
    public function selesaikan(User $pengguna, string $connection, string $cooperativeId, string $opnameId): void
    {
        $db = DB::connection($connection);

        $db->transaction(function () use ($db, $connection, $cooperativeId, $opnameId, $pengguna) {
            $opname = $this->kunciOpnameDraft($db, $cooperativeId, $opnameId);
            $gudang = $this->kunciGudangUnit($db, $cooperativeId, $opname->warehouse_id);
            $this->periksaIzin($pengguna, $db, $gudang);

            $items = $db->table('stock_opname_items')
                ->where('stock_opname_id', $opnameId)
                ->get();

            if ($items->isEmpty()) {
                throw new InvalidArgumentException('Opname ini tidak memiliki barang untuk dihitung.');
            }

            if ($items->contains(fn ($i) => $i->counted_quantity === null)) {
                throw new InvalidArgumentException('Semua barang dalam opname harus sudah dihitung sebelum diselesaikan.');
            }

            foreach ($items as $item) {
                $terkini = $this->saldoKombinasi($db, $opname->warehouse_id, $item->product_id, $item->batch_id);
                $selisih = round((float) $item->counted_quantity - $terkini, 3);

                if (abs($selisih) >= 0.0005) {
                    $this->stok->catat(
                        $connection,
                        $cooperativeId,
                        $opname->warehouse_id,
                        $item->product_id,
                        $selisih,
                        'koreksi',
                        "OPNAME:{$opnameId}",
                        $item->batch_id
                    );
                }

                $db->table('stock_opname_items')
                    ->where('id', $item->id)
                    ->update([
                        'system_quantity' => $terkini,
                        'difference' => $selisih,
                        'updated_at' => now(),
                    ]);
            }

            $db->table('stock_opnames')
                ->where('id', $opnameId)
                ->update([
                    'status' => 'selesai',
                    'finalized_by' => $pengguna->id,
                    'finalized_at' => now(),
                    'updated_at' => now(),
                ]);
        });
    }

    private function kunciOpnameDraft(Connection $db, string $cooperativeId, string $opnameId): object
    {
        $opname = $db->table('stock_opnames')
            ->where('id', $opnameId)
            ->where('cooperative_id', $cooperativeId)
            ->lockForUpdate()
            ->first();

        if ($opname === null) {
            throw new InvalidArgumentException('Opname tidak ditemukan di koperasi ini.');
        }

        if ($opname->status !== 'draft') {
            throw new InvalidArgumentException('Opname ini sudah selesai dan tidak bisa diubah lagi.');
        }

        return $opname;
    }

    private function kunciGudangUnit(Connection $db, string $cooperativeId, string $warehouseId): object
    {
        $gudang = $db->table('warehouses')
            ->where('id', $warehouseId)
            ->where('cooperative_id', $cooperativeId)
            ->lockForUpdate()
            ->first();

        if ($gudang === null) {
            throw new InvalidArgumentException('Gudang tidak ditemukan di koperasi ini.');
        }

        if ($gudang->cooperative_unit_id === null) {
            throw new InvalidArgumentException('Opname hanya bisa dilakukan di gudang unit, bukan gudang koperasi induk.');
        }

        return $gudang;
    }

    private function periksaIzin(User $pengguna, Connection $db, object $gudang): void
    {
        $organisasiUnit = $db->table('cooperative_units')
            ->where('id', $gudang->cooperative_unit_id)
            ->value('organization_id');

        if (! $this->access->can($pengguna, 'stok.opname', 'organization', $organisasiUnit)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin stok opname di unit tersebut.');
        }
    }

    private function saldoKombinasi(Connection $db, string $warehouseId, string $productId, ?string $batchId): float
    {
        $query = $db->table('stock_movements')
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId);

        if ($batchId === null) {
            $query->whereNull('batch_id');
        } else {
            $query->where('batch_id', $batchId);
        }

        return (float) $query->sum('quantity');
    }

    private function cariItem(Connection $db, string $opnameId, string $productId, ?string $batchId): ?object
    {
        $query = $db->table('stock_opname_items')
            ->where('stock_opname_id', $opnameId)
            ->where('product_id', $productId);

        if ($batchId === null) {
            $query->whereNull('batch_id');
        } else {
            $query->where('batch_id', $batchId);
        }

        return $query->first();
    }
}
