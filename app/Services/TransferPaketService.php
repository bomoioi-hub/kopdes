<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Ekspor penjualan offline dari unit ke paket transfer terenkripsi, dan impor paket tersebut ke database regional.
 *
 * Format paket versi 2 hanya memuat amplop (id, pengirim, ciphertext, tanda tangan). Isi asli, yaitu metadata
 * koperasi dan unit beserta daftar penjualan, berada di dalam ciphertext.
 *
 * Urutan impor:
 * 1. Kunci publik pengirim diambil dari registri. Pengirim tanpa kunci terdaftar ditolak.
 * 2. Tanda tangan diverifikasi. Paket yang tidak cocok tidak pernah dibuka.
 * 3. Isi dibuka dengan kunci privat penerima, lalu metadata dan kepemilikan unit diperiksa.
 * 4. Pengirim harus memiliki izin penjualan di unit tersebut saat ini.
 * 5. Paket yang sama tidak bisa diimpor dua kali, lalu paket disimpan di staging sebagai tertahan.
 */
class TransferPaketService
{
    private const LOCAL_CONNECTION = 'kopdes_local';

    private const VERSI = 2;

    public function __construct(
        private KriptografiPaketService $kripto,
        private KunciManajerService $kunci,
        private AccessChecker $access,
    ) {
    }

    /**
     * Membuat paket terenkripsi dari penjualan lokal yang belum tersinkron. Mengembalikan JSON amplop paket.
     */
    public function ekspor(string $cooperativeId, string $unitId, int $pengirimId, string $signSecretPengirim, string $boxPublicPenerima): string
    {
        $isi = [
            'id' => (string) Str::uuid(),
            'dibuat' => now()->toIso8601String(),
            'koperasi_id' => $cooperativeId,
            'unit_id' => $unitId,
            'pengirim_user_id' => $pengirimId,
            'penjualan' => $this->penjualanTertunda(),
        ];

        $segel = $this->kripto->segel(
            $isi['id'],
            json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            $boxPublicPenerima,
            $signSecretPengirim
        );

        return json_encode([
            'versi' => self::VERSI,
            'id' => $isi['id'],
            'pengirim_user_id' => $pengirimId,
            'ciphertext' => $segel['ciphertext'],
            'signature' => $segel['signature'],
        ], JSON_UNESCAPED_SLASHES);
    }

    /**
     * Memvalidasi dan menyimpan paket ke staging. Mengembalikan tanda terima untuk diberikan ke unit.
     *
     * @param  array{sign_public: string, box_public: string, box_secret: string}  $kunciPenerima
     * @return array{id: string, jumlah_penjualan: int, pengirim_user_id: int, status: string}
     */
    public function impor(string $koneksiRegional, string $cooperativeId, string $unitId, string $jsonPaket, array $kunciPenerima): array
    {
        $amplop = json_decode($jsonPaket, true);

        if (! is_array($amplop) || ($amplop['versi'] ?? null) !== self::VERSI) {
            throw new InvalidArgumentException('Format paket tidak dikenali.');
        }

        foreach (['id', 'pengirim_user_id', 'ciphertext', 'signature'] as $bagian) {
            if (! isset($amplop[$bagian])) {
                throw new InvalidArgumentException("Paket tidak lengkap: {$bagian} tidak ada.");
            }
        }

        $pengirimId = (int) $amplop['pengirim_user_id'];
        $kunciPengirim = $this->kunci->ambil($pengirimId);

        if ($kunciPengirim === null) {
            throw new InvalidArgumentException('Pengirim belum memiliki kunci aktif atau kuncinya sudah dicabut. Paket ditolak.');
        }

        $isiJson = $this->kripto->bukaSegel(
            (string) $amplop['id'],
            (string) $amplop['ciphertext'],
            (string) $amplop['signature'],
            $kunciPengirim['sign_public'],
            $kunciPenerima
        );

        $isi = json_decode($isiJson, true);

        if (! is_array($isi)) {
            throw new InvalidArgumentException('Isi paket rusak.');
        }

        if (($isi['id'] ?? null) !== $amplop['id'] || (int) ($isi['pengirim_user_id'] ?? 0) !== $pengirimId) {
            throw new InvalidArgumentException('Identitas di dalam paket tidak cocok dengan amplopnya.');
        }

        if (($isi['koperasi_id'] ?? null) !== $cooperativeId || ($isi['unit_id'] ?? null) !== $unitId) {
            throw new InvalidArgumentException('Paket ini bukan milik unit yang sedang diimpor.');
        }

        $db = DB::connection($koneksiRegional);

        $organisasi = $db->table('cooperative_units')->where('id', $unitId)->value('organization_id');
        $pengirim = User::on('kopdes_national')->find($pengirimId);

        if ($organisasi === null || $pengirim === null || ! $this->access->can($pengirim, 'penjualan.buat', 'organization', $organisasi)) {
            throw new InvalidArgumentException('Pengirim tidak memiliki izin penjualan di unit ini.');
        }

        if ($db->table('import_packages')->where('id', $isi['id'])->exists()) {
            throw new InvalidArgumentException('Paket ini sudah pernah diimpor.');
        }

        $penjualan = $isi['penjualan'] ?? [];
        $kunciJual = array_column($penjualan, 'idempotency_key');

        if (count($kunciJual) !== count(array_unique($kunciJual))) {
            throw new InvalidArgumentException('Paket memuat kunci penjualan ganda.');
        }

        $db->transaction(function () use ($db, $isi, $penjualan, $cooperativeId, $unitId, $pengirimId) {
            $db->table('import_packages')->insert([
                'id' => $isi['id'],
                'cooperative_id' => $cooperativeId,
                'cooperative_unit_id' => $unitId,
                'pengirim_user_id' => $pengirimId,
                'checksum' => hash('sha256', (string) json_encode($isi)),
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
            'pengirim_user_id' => $pengirimId,
            'status' => 'tertahan',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function penjualanTertunda(): array
    {
        $lokal = DB::connection(self::LOCAL_CONNECTION);

        return $lokal->table('local_sales')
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
                    'discount' => (float) $jual->discount,
                    'tax_persen' => (float) $jual->tax_persen,
                    'payment_method' => $jual->metode_bayar ?: 'tunai',
                    'payment_provider' => $jual->penyedia_bayar,
                    'alasan_diskon' => $jual->alasan_diskon,
                    'change_amount' => (float) $jual->change_amount,
                    'created_at' => (string) $jual->created_at,
                    'items' => $barang,
                ];
            })
            ->values()
            ->all();
    }
}
