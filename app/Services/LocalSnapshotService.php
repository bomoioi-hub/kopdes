<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Menyalin data yang dibutuhkan kasir saat offline dari database regional ke database lokal unit:
 * produk aktif, harga jual yang berlaku, HPP, dan jatah stok unit.
 *
 * Penyegaran tidak mengatur ulang sold_since_sync. Penjualan lokal yang belum dikirim tetap
 * mengurangi sisa jatah. Pengaturan ulang hanya dilakukan oleh proses sinkronisasi.
 */
class LocalSnapshotService
{
    private const LOCAL_CONNECTION = 'kopdes_local';

    /**
     * @return array{produk: int, jatah: int}
     */
    public function segarkan(string $koneksiRegional, string $cooperativeId, string $unitId): array
    {
        $regional = DB::connection($koneksiRegional);
        $lokal = DB::connection(self::LOCAL_CONNECTION);

        $produk = $regional->table('products as p')
            ->where('p.cooperative_id', $cooperativeId)
            ->where('p.status', 'aktif')
            ->get(['p.id', 'p.code', 'p.name'])
            ->map(function ($p) use ($regional) {
                return [
                    'id' => $p->id,
                    'code' => $p->code,
                    'name' => $p->name,
                    'unit_price' => $this->hargaBerlaku($regional, $p->id),
                    'unit_cost' => $this->hargaBeliTerakhir($regional, $p->id),
                ];
            })
            ->all();

        $jatah = $regional->table('stock_allocations')
            ->where('cooperative_unit_id', $unitId)
            ->get(['product_id', 'allocated_quantity'])
            ->map(fn ($a) => ['product_id' => $a->product_id, 'allocated_quantity' => (float) $a->allocated_quantity])
            ->all();

        $lokal->transaction(function () use ($lokal, $produk, $jatah) {
            $lokal->table('local_products')->delete();

            foreach ($produk as $p) {
                $lokal->table('local_products')->insert([
                    'id' => $p['id'],
                    'code' => $p['code'],
                    'name' => $p['name'],
                    'unit_price' => $p['unit_price'],
                    'unit_cost' => $p['unit_cost'],
                    'synced_from' => now()->toIso8601String(),
                ]);
            }

            foreach ($jatah as $a) {
                $lokal->table('local_allocations')->updateOrInsert(
                    ['product_id' => $a['product_id']],
                    ['allocated_quantity' => $a['allocated_quantity']]
                );
            }
        });

        return ['produk' => count($produk), 'jatah' => count($jatah)];
    }

    private function hargaBerlaku($regional, string $productId): float
    {
        return (float) ($regional->table('product_prices')
            ->where('product_id', $productId)
            ->where('effective_from', '<=', now()->toDateString())
            ->orderByDesc('effective_from')
            ->value('price') ?? 0);
    }

    /**
     * Sama dengan dasar HPP di PosSaleService: harga beli terakhir dari pesanan yang sudah diterima.
     */
    private function hargaBeliTerakhir($regional, string $productId): float
    {
        return (float) ($regional->table('purchase_order_items')
            ->where('product_id', $productId)
            ->where('quantity_received', '>', 0)
            ->orderByDesc('id')
            ->value('unit_cost') ?? 0);
    }
}
