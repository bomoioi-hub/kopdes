<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Transaksi penjualan di kasir unit, di database regional.
 *
 * Aturan:
 * - Kasir harus memiliki izin penjualan di unit tersebut.
 * - Harga diambil dari riwayat harga produk yang berlaku hari ini, bukan dari input kasir.
 * - Jumlah pembayaran harus sama persis dengan total. Pembayaran transfer dan QRIS wajib mencatat penyedianya.
 * - Stok dikurangi lewat StockService, di dalam transaksi yang sama. Jika salah satu gagal, semuanya dibatalkan.
 * - Kunci idempotensi memastikan kiriman ulang dari kasir (misalnya setelah koneksi putus) tidak membuat penjualan ganda.
 */
class PosSaleService
{
    private const METODE = ['tunai', 'transfer', 'qris'];

    public function __construct(private AccessChecker $access, private StockService $stok, private JurnalService $jurnal)
    {
    }

    /**
     * @param array<int, array{product_id: string, quantity: float|int}> $barang
     * @param array<int, array{method: string, amount: float|int, provider?: string|null}> $pembayaran
     * @return string id penjualan
     */
    public function buatTransaksi(
        string $connection,
        string $cooperativeId,
        string $unitId,
        string $warehouseId,
        User $kasir,
        string $kunciIdempotensi,
        array $barang,
        array $pembayaran,
        float $diskon = 0.0,
        float $pajakPersen = 0.0,
        ?string $waktuTransaksi = null,
        ?string $alasanDiskon = null
    ): string {
        $db = DB::connection($connection);

        $unit = $db->table('cooperative_units')
            ->where('id', $unitId)
            ->where('cooperative_id', $cooperativeId)
            ->first();

        if ($unit === null) {
            throw new InvalidArgumentException('Unit tidak berada di bawah koperasi ini.');
        }

        if (! $this->access->can($kasir, 'penjualan.buat', 'organization', $unit->organization_id)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin penjualan di unit ini.');
        }

        $gudangUnit = $db->table('warehouses')
            ->where('id', $warehouseId)
            ->where('cooperative_id', $cooperativeId)
            ->where('cooperative_unit_id', $unitId)
            ->exists();

        if (! $gudangUnit) {
            throw new InvalidArgumentException('Gudang tidak termasuk milik unit ini.');
        }

        if (trim($kunciIdempotensi) === '') {
            throw new InvalidArgumentException('Kunci idempotensi wajib diisi.');
        }

        // Kiriman ulang dengan kunci yang sama cukup mengembalikan penjualan yang sudah ada.
        $sudahAda = $this->cariPenjualan($db, $cooperativeId, $unitId, $kunciIdempotensi);

        if ($sudahAda !== null) {
            return $sudahAda;
        }

        if ($barang === []) {
            throw new InvalidArgumentException('Keranjang belanja kosong.');
        }

        [$baris, $subtotal] = $this->hitungBarang($db, $cooperativeId, $barang);

        if ($diskon < 0 || $diskon > $subtotal) {
            throw new InvalidArgumentException('Diskon tidak valid.');
        }

        if ($pajakPersen < 0) {
            throw new InvalidArgumentException('Persentase pajak tidak valid.');
        }

        if ($diskon > 0) {
            $this->periksaDiskon($kasir, $unit->organization_id, $diskon, $subtotal, $alasanDiskon);
        }

        $dasar = $subtotal - $diskon;
        $pajak = round($dasar * $pajakPersen / 100, 2);
        $total = round($dasar + $pajak, 2);

        $this->periksaPembayaran($pembayaran, $total);

        return $db->transaction(function () use ($db, $connection, $cooperativeId, $unitId, $kasir, $warehouseId, $kunciIdempotensi, $baris, $pembayaran, $subtotal, $diskon, $pajak, $total, $waktuTransaksi, $alasanDiskon) {
            $id = (string) Str::uuid();

            try {
                $db->table('sales')->insert([
                    'id' => $id,
                    'cooperative_id' => $cooperativeId,
                    'cooperative_unit_id' => $unitId,
                    'warehouse_id' => $warehouseId,
                    'cashier_user_id' => $kasir->id,
                    'idempotency_key' => $kunciIdempotensi,
                    'subtotal' => $subtotal,
                    'discount' => $diskon,
                    'tax' => $pajak,
                    'total' => $total,
                    'status' => 'selesai',
                    'waktu_transaksi' => $waktuTransaksi ?? now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($diskon > 0) {
                    $db->table('log_diskon')->insert([
                        'cooperative_unit_id' => $unitId,
                        'sale_id' => $id,
                        'kasir_user_id' => $kasir->id,
                        'diskon' => $diskon,
                        'persen' => round($diskon / $subtotal * 100, 2),
                        'alasan' => trim((string) $alasanDiskon),
                        'created_at' => now(),
                    ]);
                }
            } catch (QueryException $e) {
                // Kiriman bersamaan dengan kunci yang sama: ambil yang sudah tersimpan.
                $sudahAda = $this->cariPenjualan($db, $cooperativeId, $unitId, $kunciIdempotensi);

                if ($sudahAda !== null) {
                    return $sudahAda;
                }

                throw $e;
            }

            $hpp = 0.0;

            foreach ($baris as $item) {
                $db->table('sale_items')->insert([
                    'sale_id' => $id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'unit_cost' => $item['unit_cost'],
                    'line_total' => $item['line_total'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $hpp += round($item['quantity'] * $item['unit_cost'], 2);

                // Barang diambil dari batch yang paling cepat kedaluwarsa lebih dulu (FEFO).
                foreach ($this->stok->alokasiFefo($connection, $cooperativeId, $warehouseId, $item['product_id'], $item['quantity']) as $bagian) {
                    $this->stok->catat($connection, $cooperativeId, $warehouseId, $item['product_id'], -$bagian['quantity'], 'keluar', "POS:{$id}", $bagian['batch_id']);
                }
            }

            foreach ($pembayaran as $p) {
                $db->table('payments')->insert([
                    'sale_id' => $id,
                    'method' => $p['method'],
                    'amount' => round((float) $p['amount'], 2),
                    'provider' => $p['provider'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Jurnal penjualan: kas masuk sesuai pembayaran, pendapatan diakui, dan HPP dibebankan dari persediaan.
            $baris = [];

            foreach ($pembayaran as $p) {
                $baris[] = ['akun' => '1-1000', 'debit' => round((float) $p['amount'], 2)];
            }

            $baris[] = ['akun' => '4-1000', 'kredit' => $total];

            if ($hpp > 0) {
                $baris[] = ['akun' => '5-1000', 'debit' => $hpp];
                $baris[] = ['akun' => '1-2000', 'kredit' => $hpp];
            }

            $this->jurnal->catat($connection, $cooperativeId, 'Penjualan POS', "POS:{$id}", $baris);

            return $id;
        });
    }

    /**
     * Kunci idempotensi hanya boleh dipakai ulang oleh unit yang sama (pengiriman ulang). Jika kunci yang sama
     * ternyata milik unit lain, penjualan itu ditolak dengan jelas, bukan diabaikan diam-diam.
     */
    private function cariPenjualan($db, string $cooperativeId, string $unitId, string $kunci): ?string
    {
        $penjualan = $db->table('sales')
            ->where('cooperative_id', $cooperativeId)
            ->where('idempotency_key', $kunci)
            ->first(['id', 'cooperative_unit_id']);

        if ($penjualan === null) {
            return null;
        }

        if ((string) $penjualan->cooperative_unit_id !== $unitId) {
            throw new InvalidArgumentException('Kunci penjualan ini sudah dipakai oleh unit lain. Penjualan tidak dicatat dan perlu ditinjau.');
        }

        return (string) $penjualan->id;
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: float}
     */
    private function hitungBarang($db, string $cooperativeId, array $barang): array
    {
        $baris = [];
        $subtotal = 0.0;

        foreach ($barang as $item) {
            $productId = (string) ($item['product_id'] ?? '');
            $jumlah = (float) ($item['quantity'] ?? 0);

            if ($jumlah <= 0) {
                throw new InvalidArgumentException('Jumlah barang harus lebih dari nol.');
            }

            $milikKoperasi = $db->table('products')
                ->where('id', $productId)
                ->where('cooperative_id', $cooperativeId)
                ->exists();

            if (! $milikKoperasi) {
                throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
            }

            $harga = $db->table('product_prices')
                ->where('product_id', $productId)
                ->where('effective_from', '<=', now()->toDateString())
                ->orderByDesc('effective_from')
                ->value('price');

            if ($harga === null) {
                throw new InvalidArgumentException('Produk ini belum memiliki harga yang berlaku.');
            }

            $hargaSatuan = (float) $harga;
            $totalBaris = round($jumlah * $hargaSatuan, 2);
            $subtotal += $totalBaris;

            $baris[] = [
                'product_id' => $productId,
                'quantity' => $jumlah,
                'unit_price' => $hargaSatuan,
                'unit_cost' => $this->hargaBeliTerakhir($db, $productId),
                'line_total' => $totalBaris,
            ];
        }

        return [$baris, round($subtotal, 2)];
    }

    /**
     * Harga beli terakhir dari pesanan pembelian yang sudah diterima. Dipakai sebagai dasar HPP.
     * Catatan: ini pendekatan sederhana, bukan metode rata-rata bergerak atau FIFO.
     */
    private function hargaBeliTerakhir($db, string $productId): float
    {
        return (float) ($db->table('purchase_order_items')
            ->where('product_id', $productId)
            ->where('quantity_received', '>', 0)
            ->orderByDesc('id')
            ->value('unit_cost') ?? 0);
    }

    private function periksaPembayaran(array $pembayaran, float $total): void
    {
        if ($pembayaran === []) {
            throw new InvalidArgumentException('Pembayaran wajib diisi.');
        }

        $jumlah = 0.0;

        foreach ($pembayaran as $p) {
            $metode = (string) ($p['method'] ?? '');
            $nilai = (float) ($p['amount'] ?? 0);

            if (! in_array($metode, self::METODE, true)) {
                throw new InvalidArgumentException("Metode pembayaran tidak dikenal: {$metode}");
            }

            if ($nilai <= 0) {
                throw new InvalidArgumentException('Nilai pembayaran harus lebih dari nol.');
            }

            if ($metode !== 'tunai' && empty($p['provider'])) {
                throw new InvalidArgumentException("Pembayaran {$metode} wajib mencatat penyedianya.");
            }

            $jumlah += $nilai;
        }

        if (abs(round($jumlah, 2) - $total) >= 0.005) {
            throw new InvalidArgumentException('Jumlah pembayaran harus sama dengan total transaksi.');
        }
    }

    /**
     * Aturan diskon: hanya pemegang izin penjualan.diskon, alasan wajib diisi, dan besarnya tidak melebihi batas
     * persentase dari subtotal yang ditetapkan di konfigurasi.
     */
    public function periksaDiskon(User $pemberi, string $organisasi, float $diskon, float $subtotal, ?string $alasan): void
    {
        if (! $this->access->can($pemberi, 'penjualan.diskon', 'organization', $organisasi)) {
            throw new AuthorizationException('Hanya manajer unit yang boleh memberi diskon.');
        }

        if (trim((string) $alasan) === '') {
            throw new InvalidArgumentException('Alasan diskon wajib diisi.');
        }

        $persen = $subtotal > 0 ? $diskon / $subtotal * 100 : 0;
        $maks = (float) config('kopdes.penjualan.diskon_maks_persen', 50);

        if ($persen > $maks + 0.0001) {
            throw new InvalidArgumentException("Diskon melebihi batas {$maks} persen dari subtotal.");
        }
    }
}
