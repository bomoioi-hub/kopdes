<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pesanan pembelian ke pemasok, dan penerimaan barangnya ke gudang koperasi induk.
 *
 * Aturan:
 * - Hanya pengguna dengan izin pengadaan.kelola di koperasi induk yang bisa membuat dan menerima pesanan.
 * - Barang yang diterima boleh sebagian. Jumlah terima tidak boleh melebihi sisa pesanan.
 * - Setiap penerimaan dicatat sebagai barang masuk ke gudang koperasi induk, dengan batch dan tanggal kedaluwarsa.
 * - Pesanan hanya bisa dibatalkan jika belum ada barang yang diterima.
 */
class PengadaanService
{
    private const SELISIH = 0.0005;

    public function __construct(private AccessChecker $access, private StockService $stok, private JurnalService $jurnal)
    {
    }

    /**
     * @param array<int, array{product_id: string, quantity: float|int, unit_cost: float|int}> $barang
     */
    public function buatPesanan(User $pengguna, string $connection, string $cooperativeId, string $supplierId, array $barang): string
    {
        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $cooperativeId, $supplierId, $barang, $pengguna) {
            $this->periksaIzin($pengguna, $db, $cooperativeId);

            $pemasokCocok = $db->table('suppliers')
                ->where('id', $supplierId)
                ->where('cooperative_id', $cooperativeId)
                ->exists();

            if (! $pemasokCocok) {
                throw new InvalidArgumentException('Pemasok tidak ditemukan di koperasi ini.');
            }

            if ($barang === []) {
                throw new InvalidArgumentException('Daftar barang pesanan kosong.');
            }

            $id = (string) Str::uuid();

            $db->table('purchase_orders')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'supplier_id' => $supplierId,
                'status' => 'dipesan',
                'created_by' => $pengguna->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($barang as $item) {
                $jumlah = (float) ($item['quantity'] ?? 0);
                $harga = (float) ($item['unit_cost'] ?? -1);

                if ($jumlah <= 0) {
                    throw new InvalidArgumentException('Jumlah pesanan harus lebih dari nol.');
                }

                if ($harga < 0) {
                    throw new InvalidArgumentException('Harga beli tidak boleh negatif.');
                }

                $produkMilikKoperasi = $db->table('products')
                    ->where('id', $item['product_id'])
                    ->where('cooperative_id', $cooperativeId)
                    ->exists();

                if (! $produkMilikKoperasi) {
                    throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
                }

                $db->table('purchase_order_items')->insert([
                    'purchase_order_id' => $id,
                    'product_id' => $item['product_id'],
                    'quantity_ordered' => $jumlah,
                    'quantity_received' => 0,
                    'unit_cost' => round($harga, 2),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $id;
        });
    }

    /**
     * @param array<int, array{item_id: int, quantity: float|int, kode_batch: string, kedaluwarsa?: string|null}> $terima
     */
    public function terimaBarang(User $pengguna, string $connection, string $cooperativeId, string $pesananId, string $gudangKoperasiId, array $terima): void
    {
        $db = DB::connection($connection);

        $db->transaction(function () use ($db, $connection, $cooperativeId, $pesananId, $gudangKoperasiId, $terima, $pengguna) {
            $this->periksaIzin($pengguna, $db, $cooperativeId);

            $pesanan = $db->table('purchase_orders')
                ->where('id', $pesananId)
                ->where('cooperative_id', $cooperativeId)
                ->lockForUpdate()
                ->first();

            if ($pesanan === null) {
                throw new InvalidArgumentException('Pesanan tidak ditemukan di koperasi ini.');
            }

            if (! in_array($pesanan->status, ['dipesan', 'sebagian'], true)) {
                throw new InvalidArgumentException('Pesanan ini sudah tidak bisa menerima barang.');
            }

            $gudang = $db->table('warehouses')
                ->where('id', $gudangKoperasiId)
                ->where('cooperative_id', $cooperativeId)
                ->whereNull('cooperative_unit_id')
                ->exists();

            if (! $gudang) {
                throw new InvalidArgumentException('Barang pesanan hanya bisa diterima di gudang koperasi induk.');
            }

            if ($terima === []) {
                throw new InvalidArgumentException('Tidak ada barang yang diterima.');
            }

            foreach ($terima as $t) {
                $baris = $db->table('purchase_order_items')
                    ->where('id', $t['item_id'])
                    ->where('purchase_order_id', $pesananId)
                    ->lockForUpdate()
                    ->first();

                if ($baris === null) {
                    throw new InvalidArgumentException('Baris pesanan tidak termasuk dalam pesanan ini.');
                }

                $jumlah = (float) $t['quantity'];
                $sisa = (float) $baris->quantity_ordered - (float) $baris->quantity_received;

                if ($jumlah <= 0) {
                    throw new InvalidArgumentException('Jumlah terima harus lebih dari nol.');
                }

                if ($jumlah > $sisa + self::SELISIH) {
                    throw new InvalidArgumentException("Jumlah terima melebihi sisa pesanan (sisa: {$sisa}).");
                }

                $idBatch = $this->stok->batchUntuk(
                    $connection,
                    $cooperativeId,
                    $gudangKoperasiId,
                    $baris->product_id,
                    trim((string) ($t['kode_batch'] ?? '')),
                    $t['kedaluwarsa'] ?? null
                );

                $this->stok->catat($connection, $cooperativeId, $gudangKoperasiId, $baris->product_id, $jumlah, 'masuk', "PO:{$pesananId}", $idBatch);

                // Barang yang masuk menambah persediaan, dan utang ke pemasok bertambah sebesar nilai belinya.
                $nilai = round($jumlah * (float) $baris->unit_cost, 2);

                if ($nilai > 0) {
                    $this->jurnal->catat($connection, $cooperativeId, 'Penerimaan barang pesanan', "PO:{$pesananId}", [
                        ['akun' => '1-2000', 'debit' => $nilai],
                        ['akun' => '2-1000', 'kredit' => $nilai],
                    ]);
                }

                $db->table('purchase_order_items')
                    ->where('id', $baris->id)
                    ->update([
                        'quantity_received' => (float) $baris->quantity_received + $jumlah,
                        'updated_at' => now(),
                    ]);
            }

            $semua = $db->table('purchase_order_items')->where('purchase_order_id', $pesananId)->get();
            $dipesan = $semua->sum(fn ($i) => (float) $i->quantity_ordered);
            $diterima = $semua->sum(fn ($i) => (float) $i->quantity_received);

            $db->table('purchase_orders')
                ->where('id', $pesananId)
                ->update([
                    'status' => $diterima + self::SELISIH >= $dipesan ? 'diterima' : 'sebagian',
                    'updated_at' => now(),
                ]);
        });
    }

    public function batalkanPesanan(User $pengguna, string $connection, string $cooperativeId, string $pesananId): void
    {
        $db = DB::connection($connection);

        $db->transaction(function () use ($db, $cooperativeId, $pesananId, $pengguna) {
            $this->periksaIzin($pengguna, $db, $cooperativeId);

            $pesanan = $db->table('purchase_orders')
                ->where('id', $pesananId)
                ->where('cooperative_id', $cooperativeId)
                ->lockForUpdate()
                ->first();

            if ($pesanan === null) {
                throw new InvalidArgumentException('Pesanan tidak ditemukan di koperasi ini.');
            }

            if ($pesanan->status !== 'dipesan') {
                throw new InvalidArgumentException('Pesanan hanya bisa dibatalkan sebelum ada barang yang diterima.');
            }

            $db->table('purchase_orders')
                ->where('id', $pesananId)
                ->update(['status' => 'dibatalkan', 'updated_at' => now()]);
        });
    }

    private function periksaIzin(User $pengguna, Connection $db, string $cooperativeId): void
    {
        $organisasi = $db->table('cooperatives')->where('id', $cooperativeId)->value('organization_id');

        if ($organisasi === null) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan.');
        }

        if (! $this->access->can($pengguna, 'pengadaan.kelola', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin pengadaan di koperasi ini.');
        }
    }
}
