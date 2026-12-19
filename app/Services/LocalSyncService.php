<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Mengirim penjualan offline yang belum tersinkron dari database lokal ke database regional.
 *
 * Aturan:
 * - Setiap penjualan dicatat ulang lewat PosSaleService dengan kunci idempotensi yang sama. Jika pengiriman
 *   terputus dan diulang, penjualan yang sudah masuk tidak akan tercatat dua kali.
 * - Penjualan yang harganya sudah berubah di pusat tidak dikirim otomatis. Alasannya ditandai di sync_error
 *   untuk ditinjau.
 * - Penjualan yang ditolak pusat, misalnya karena stok tidak cukup, tetap tertunda dan alasannya dicatat.
 * - Setelah berhasil, jumlah terjual dikurangi sesuai barang yang terkirim, sehingga sisa jatah kembali
 *   mencerminkan penjualan yang belum tersinkron.
 * - HPP tetap dihitung ulang oleh pusat dari harga beli terakhir di pusat. Angka HPP lokal hanya dipakai
 *   untuk laporan lokal, sehingga keduanya bisa berbeda.
 */
class LocalSyncService
{
    private const LOCAL_CONNECTION = 'kopdes_local';

    public function __construct(private PosSaleService $pusat)
    {
    }

    /**
     * @return array{terkirim: int, tertunda: int}
     */
    public function kirimTertunda(string $koneksiRegional, string $cooperativeId, string $unitId, string $gudangId): array
    {
        $lokal = DB::connection(self::LOCAL_CONNECTION);
        $terkirim = 0;
        $tertunda = 0;

        $penjualan = $lokal->table('local_sales')->whereNull('synced_at')->orderBy('created_at')->orderBy('id')->get();

        foreach ($penjualan as $jual) {
            try {
                $this->kirimSatu($koneksiRegional, $cooperativeId, $unitId, $gudangId, $jual);
                $terkirim++;
            } catch (Throwable $e) {
                $lokal->table('local_sales')->where('id', $jual->id)->update([
                    'sync_error' => $e->getMessage(),
                    'updated_at' => now(),
                ]);
                $tertunda++;
            }
        }

        return ['terkirim' => $terkirim, 'tertunda' => $tertunda];
    }

    private function kirimSatu(string $koneksiRegional, string $cooperativeId, string $unitId, string $gudangId, object $jual): void
    {
        $lokal = DB::connection(self::LOCAL_CONNECTION);
        $baris = $lokal->table('local_sale_items')->where('sale_id', $jual->id)->get();

        $barang = [];

        foreach ($baris as $b) {
            $hargaPusat = (float) (DB::connection($koneksiRegional)->table('product_prices')
                ->where('product_id', $b->product_id)
                ->where('effective_from', '<=', now()->toDateString())
                ->orderByDesc('effective_from')
                ->value('price') ?? 0);

            if (abs($hargaPusat - (float) $b->unit_price) > 0.005) {
                throw new InvalidArgumentException('Harga produk di pusat sudah berubah sejak penjualan offline dicatat. Penjualan perlu ditinjau.');
            }

            $barang[] = ['product_id' => $b->product_id, 'quantity' => (float) $b->quantity];
        }

        $kasir = User::on('kopdes_national')->find($jual->cashier_user_id);

        if ($kasir === null) {
            throw new InvalidArgumentException('Akun kasir tidak ditemukan di database nasional.');
        }

        $this->pusat->buatTransaksi(
            $koneksiRegional,
            $cooperativeId,
            $unitId,
            $gudangId,
            $kasir,
            $jual->idempotency_key,
            $barang,
            [['method' => $jual->metode_bayar ?: 'tunai', 'amount' => (float) $jual->total, 'provider' => $jual->penyedia_bayar]],
            diskon: (float) $jual->discount,
            pajakPersen: (float) $jual->tax_persen,
            waktuTransaksi: (string) $jual->created_at,
            alasanDiskon: $jual->alasan_diskon
        );

        $lokal->transaction(function () use ($lokal, $jual, $baris) {
            foreach ($baris as $b) {
                $lokal->table('local_allocations')
                    ->where('product_id', $b->product_id)
                    ->decrement('sold_since_sync', (float) $b->quantity);
            }

            $lokal->table('local_sales')->where('id', $jual->id)->update([
                'synced_at' => now(),
                'sync_error' => null,
                'updated_at' => now(),
            ]);
        });
    }
}
