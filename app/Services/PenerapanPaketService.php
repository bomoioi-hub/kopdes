<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Menerapkan paket transfer yang sudah lolos impor menjadi penjualan resmi di database regional.
 *
 * Aturan:
 * - Setiap penjualan dicatat lewat PosSaleService dengan kunci idempotensi dari paket, sehingga penerapan ulang
 *   tidak mencatat penjualan dua kali.
 * - Penjualan yang harga pusatnya sudah berubah atau stoknya tidak cukup tetap tertahan, dan alasannya dicatat
 *   di sync_error untuk dicoba lagi setelah masalahnya diselesaikan.
 * - Paket ditandai diterapkan hanya jika seluruh penjualan di dalamnya sudah diterapkan.
 */
class PenerapanPaketService
{
    public function __construct(private PosSaleService $pusat)
    {
    }

    /**
     * @return array{diterapkan: int, tertahan: int}
     */
    public function terapkan(string $koneksiRegional, string $cooperativeId, string $unitId, string $gudangId, string $paketId): array
    {
        $db = DB::connection($koneksiRegional);

        $paket = $db->table('import_packages')->where('id', $paketId)->first();

        if ($paket === null) {
            throw new InvalidArgumentException('Paket tidak ditemukan.');
        }

        if ($paket->status === 'diterapkan') {
            return ['diterapkan' => 0, 'tertahan' => 0];
        }

        $diterapkan = 0;
        $tertahan = 0;

        $penjualan = $db->table('import_package_sales')
            ->where('package_id', $paketId)
            ->where('status', 'tertahan')
            ->orderBy('id')
            ->get();

        foreach ($penjualan as $baris) {
            try {
                $this->terapkanSatu($db, $koneksiRegional, $cooperativeId, $unitId, $gudangId, json_decode($baris->payload, true));

                $db->table('import_package_sales')->where('id', $baris->id)->update([
                    'status' => 'diterapkan',
                    'sync_error' => null,
                ]);
                $diterapkan++;
            } catch (Throwable $e) {
                $db->table('import_package_sales')->where('id', $baris->id)->update(['sync_error' => $e->getMessage()]);
                $tertahan++;
            }
        }

        $masihTertahan = $db->table('import_package_sales')->where('package_id', $paketId)->where('status', 'tertahan')->count();

        if ($masihTertahan === 0) {
            $db->table('import_packages')->where('id', $paketId)->update(['status' => 'diterapkan']);
        }

        return ['diterapkan' => $diterapkan, 'tertahan' => $tertahan];
    }

    private function terapkanSatu($db, string $koneksiRegional, string $cooperativeId, string $unitId, string $gudangId, array $jual): void
    {
        $barang = [];

        foreach ($jual['items'] as $item) {
            $hargaPusat = (float) ($db->table('product_prices')
                ->where('product_id', $item['product_id'])
                ->where('effective_from', '<=', now()->toDateString())
                ->orderByDesc('effective_from')
                ->value('price') ?? 0);

            if (abs($hargaPusat - (float) $item['unit_price']) > 0.005) {
                throw new InvalidArgumentException('Harga produk di pusat sudah berubah sejak penjualan offline dicatat. Perlu ditinjau.');
            }

            $barang[] = ['product_id' => $item['product_id'], 'quantity' => (float) $item['quantity']];
        }

        $kasir = User::on('kopdes_national')->find($jual['cashier_user_id']);

        if ($kasir === null) {
            throw new InvalidArgumentException('Akun kasir tidak ditemukan di database nasional.');
        }

        $this->pusat->buatTransaksi(
            $koneksiRegional,
            $cooperativeId,
            $unitId,
            $gudangId,
            $kasir,
            $jual['idempotency_key'],
            $barang,
            [['method' => $jual['payment_method'] ?? 'tunai', 'amount' => (float) $jual['total'], 'provider' => $jual['payment_provider'] ?? null]],
            diskon: (float) ($jual['discount'] ?? 0),
            pajakPersen: (float) ($jual['tax_persen'] ?? 0),
            waktuTransaksi: $jual['created_at'] ?? null,
            alasanDiskon: $jual['alasan_diskon'] ?? null
        );
    }
}
