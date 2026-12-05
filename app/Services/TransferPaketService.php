<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Ekspor penjualan offline dari unit ke paket transfer, dan impor paket tersebut ke database regional.
 *
 * Tahap ini hanya mengerjakan format paket, checksum SHA-256, validasi isi, pencegahan impor ganda,
 * staging, dan tanda terima. Enkripsi dan tanda tangan digital belum dikerjakan di sini, karena menunggu
 * keputusan tentang siapa yang memegang kunci. Paket yang dihasilkan karena itu belum aman terhadap
 * pembacaan atau perubahan oleh pihak yang memegang flashdisk.
 *
 * Format paket versi 1:
 * - versi, id, dibuat, koperasi_id, unit_id, penjualan (daftar), dan checksum.
 * - checksum adalah SHA-256 dari isi paket tanpa field checksum, yang dikodekan dengan json_encode
 *   tanpa spasi tambahan.
 */
class TransferPaketService
{
    private const LOCAL_CONNECTION = 'kopdes_local';

    private const VERSI = 1;

    /**
     * Membuat paket dari penjualan lokal yang belum tersinkron. Mengembalikan JSON paket.
     */
    public function ekspor(string $cooperativeId, string $unitId): string
    {
        $lokal = DB::connection(self::LOCAL_CONNECTION);

        $penjualan = $lokal->table('local_sales')
            ->whereNull('synced_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(function ($jual) use ($lokal) {
                $barang = $lokal->table('local_sale_items')->where('sale_id', $jual->id)->get()
                    ->map(fn ($b) => [
                        'product_id' => $b->product_id,
                        'quantity' => (float) $b->quantity,
                        'unit_price' => (float) $b->unit_price,
                        'unit_cost' => (float) $b->unit_cost,
                        'line_total' => (float) $b->line_total,
                    ])
                    ->values()
                    ->all();

                return [
                    'idempotency_key' => $jual->idempotency_key,
                    'cashier_user_id' => (int) $jual->cashier_user_id,
                    'total' => (float) $jual->total,
                    'paid' => (float) $jual->paid,
                    'change_amount' => (float) $jual->change_amount,
                    'created_at' => (string) $jual->created_at,
                    'items' => $barang,
                ];
            })
            ->values()
            ->all();

        $isi = [
            'versi' => self::VERSI,
            'id' => (string) Str::uuid(),
            'dibuat' => now()->toIso8601String(),
            'koperasi_id' => $cooperativeId,
            'unit_id' => $unitId,
            'penjualan' => $penjualan,
        ];

        $isi['checksum'] = $this->checksum($isi);

        return json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Memvalidasi dan menyimpan paket ke staging. Mengembalikan tanda terima yang bisa diberikan ke unit.
     *
     * @return array{id: string, jumlah_penjualan: int, checksum: string, status: string}
     */
    public function impor(string $koneksiRegional, string $cooperativeId, string $unitId, string $jsonPaket): array
    {
        $isi = json_decode($jsonPaket, true);

        if (! is_array($isi)) {
            throw new InvalidArgumentException('Paket tidak dapat dibaca sebagai JSON.');
        }

        if (($isi['versi'] ?? null) !== self::VERSI) {
            throw new InvalidArgumentException('Versi format paket tidak dikenali.');
        }

        $checksumDiterima = $isi['checksum'] ?? '';
        unset($isi['checksum']);

        if (! hash_equals($this->checksum($isi), (string) $checksumDiterima)) {
            throw new InvalidArgumentException('Checksum tidak cocok. Paket mungkin rusak atau sudah diubah.');
        }

        if (($isi['koperasi_id'] ?? null) !== $cooperativeId || ($isi['unit_id'] ?? null) !== $unitId) {
            throw new InvalidArgumentException('Paket ini bukan milik unit yang sedang diimpor.');
        }

        $db = DB::connection($koneksiRegional);

        if ($db->table('import_packages')->where('id', $isi['id'])->exists()) {
            throw new InvalidArgumentException('Paket ini sudah pernah diimpor.');
        }

        $penjualan = $isi['penjualan'] ?? [];
        $kunci = array_column($penjualan, 'idempotency_key');

        if (count($kunci) !== count(array_unique($kunci))) {
            throw new InvalidArgumentException('Paket memuat kunci penjualan ganda.');
        }

        $db->transaction(function () use ($db, $isi, $penjualan, $checksumDiterima, $cooperativeId, $unitId) {
            $db->table('import_packages')->insert([
                'id' => $isi['id'],
                'cooperative_id' => $cooperativeId,
                'cooperative_unit_id' => $unitId,
                'checksum' => (string) $checksumDiterima,
                'jumlah_penjualan' => count($penjualan),
                'status' => 'tertahan',
                'diterima_at' => now(),
            ]);

            foreach ($penjualan as $jual) {
                $db->table('import_package_sales')->insert([
                    'package_id' => $isi['id'],
                    'idempotency_key' => $jual['idempotency_key'],
                    'payload' => json_encode($jual, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
                ]);
            }
        });

        return [
            'id' => $isi['id'],
            'jumlah_penjualan' => count($penjualan),
            'checksum' => (string) $checksumDiterima,
            'status' => 'tertahan',
        ];
    }

    private function checksum(array $isi): string
    {
        return hash('sha256', json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }
}
