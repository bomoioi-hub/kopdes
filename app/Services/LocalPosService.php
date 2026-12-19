<?php

namespace App\Services;

use App\Models\User;
use App\Services\PosSaleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Penjualan tunai saat offline di komputer unit.
 *
 * Aturan:
 * - Jumlah yang boleh dijual per produk dibatasi sisa jatah unit (jatah dikurangi penjualan sejak sinkronisasi terakhir).
 * - Pengurangan jatah dilakukan dengan satu pembaruan bersyarat, sehingga dua penjualan bersamaan
 *   tidak bisa sama-sama lolos melewati sisa jatah.
 * - HPP diambil dari salinan lokal, bukan dari database regional.
 * - Pembayaran tunai atau non-tunai (transfer dan QRIS). Non-tunai wajib menyebut penyedia dan dicatat lunas pas.
 * - Kunci idempotensi yang sama mengembalikan penjualan yang sudah tercatat, tanpa mencatat ulang.
 */
class LocalPosService
{
    private const LOCAL_CONNECTION = 'kopdes_local';

    private const METODE = ['tunai', 'transfer', 'qris'];

    public function sisaJatah(string $productId): float
    {
        $alokasi = DB::connection(self::LOCAL_CONNECTION)->table('local_allocations')->where('product_id', $productId)->first();

        if ($alokasi === null) {
            return 0.0;
        }

        return round((float) $alokasi->allocated_quantity - (float) $alokasi->sold_since_sync, 3);
    }

    /**
     * @param  array<int, array{product_id: string, quantity: float|int}>  $barang
     */
    public function jual(int $kasirId, string $kunciIdempotensi, array $barang, float $tunai, float $diskon = 0.0, ?string $alasanDiskon = null, ?string $organisasi = null, string $metode = 'tunai', ?string $penyedia = null): string
    {
        $db = DB::connection(self::LOCAL_CONNECTION);

        if (! in_array($metode, self::METODE, true)) {
            throw new InvalidArgumentException('Metode pembayaran tidak dikenal.');
        }

        $penyedia = trim((string) $penyedia) ?: null;

        if ($metode !== 'tunai' && $penyedia === null) {
            throw new InvalidArgumentException('Penyedia pembayaran wajib diisi untuk transfer atau QRIS.');
        }

        return $db->transaction(function () use ($db, $kasirId, $kunciIdempotensi, $barang, $tunai, $diskon, $alasanDiskon, $organisasi, $metode, $penyedia) {
            $ada = $db->table('local_sales')->where('idempotency_key', $kunciIdempotensi)->value('id');

            if ($ada !== null) {
                return $ada;
            }

            $perProduk = [];

            foreach ($barang as $item) {
                $jumlah = (float) ($item['quantity'] ?? 0);

                if ($jumlah <= 0) {
                    throw new InvalidArgumentException('Jumlah barang harus lebih dari nol.');
                }

                $id = (string) ($item['product_id'] ?? '');
                $perProduk[$id] = ($perProduk[$id] ?? 0) + $jumlah;
            }

            if ($perProduk === []) {
                throw new InvalidArgumentException('Penjualan harus memiliki minimal satu barang.');
            }

            $baris = [];
            $subtotal = 0.0;

            foreach ($perProduk as $productId => $jumlah) {
                $produk = $db->table('local_products')->where('id', $productId)->first();

                if ($produk === null) {
                    throw new InvalidArgumentException('Produk tidak tersedia di database lokal. Lakukan penyegaran data terlebih dahulu.');
                }

                $totalBaris = round($jumlah * (float) $produk->unit_price, 2);
                $subtotal += $totalBaris;

                $baris[] = [
                    'product_id' => $productId,
                    'quantity' => $jumlah,
                    'unit_price' => (float) $produk->unit_price,
                    'unit_cost' => (float) $produk->unit_cost,
                    'line_total' => $totalBaris,
                ];
            }

            $subtotal = round($subtotal, 2);

            if ($diskon > 0) {
                if ($organisasi === null) {
                    throw new InvalidArgumentException('Organisasi unit diperlukan untuk memberi diskon.');
                }

                if ($diskon > $subtotal) {
                    throw new InvalidArgumentException('Diskon tidak boleh melebihi subtotal.');
                }

                $pemberi = User::on('kopdes_national')->find($kasirId);

                if ($pemberi === null) {
                    throw new InvalidArgumentException('Akun kasir tidak dikenal.');
                }

                app(PosSaleService::class)->periksaDiskon($pemberi, $organisasi, $diskon, $subtotal, $alasanDiskon);
            }

            $dasar = round($subtotal - $diskon, 2);
            $tarifPajak = (float) config('kopdes.pajak.ppn_persen', 0);
            $pajak = round($dasar * $tarifPajak / 100, 2);
            $total = round($dasar + $pajak, 2);

            // Pembayaran non-tunai dianggap lunas pas: kasir tidak menerima uang kembalian dari transfer atau QRIS.
            $dibayar = $metode === 'tunai' ? $tunai : $total;

            if ($metode === 'tunai' && $tunai + 0.005 < $total) {
                throw new InvalidArgumentException('Uang tunai kurang dari total penjualan.');
            }

            // Pengurangan jatah bersyarat: hanya berhasil jika sisa masih mencukupi saat ini.
            foreach ($baris as $b) {
                $berhasil = $db->table('local_allocations')
                    ->where('product_id', $b['product_id'])
                    // CAST diperlukan: SQLite membandingkan angka bind sebagai teks jika tidak dipaksa menjadi REAL.
                    ->whereRaw('allocated_quantity - sold_since_sync >= CAST(? AS REAL)', [$b['quantity']])
                    ->increment('sold_since_sync', $b['quantity']);

                if ($berhasil !== 1) {
                    $produk = $db->table('local_products')->where('id', $b['product_id'])->value('name');

                    throw new InvalidArgumentException("Sisa jatah untuk {$produk} tidak mencukupi. Penjualan dibatalkan.");
                }
            }

            $id = (string) Str::uuid();
            $now = now();

            $db->table('local_sales')->insert([
                'id' => $id,
                'idempotency_key' => $kunciIdempotensi,
                'cashier_user_id' => $kasirId,
                'subtotal' => $subtotal,
                'discount' => round($diskon, 2),
                'alasan_diskon' => $diskon > 0 ? trim((string) $alasanDiskon) : null,
                'tax' => $pajak,
                'tax_persen' => $tarifPajak,
                'total' => $total,
                'paid' => round($dibayar, 2),
                'change_amount' => round($dibayar - $total, 2),
                'metode_bayar' => $metode,
                'penyedia_bayar' => $metode === 'tunai' ? null : $penyedia,
                'synced_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($baris as $b) {
                $db->table('local_sale_items')->insert(['sale_id' => $id] + $b);
            }

            return $id;
        });
    }
}
