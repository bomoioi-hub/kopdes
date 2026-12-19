<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Distribusi barang dari gudang koperasi induk ke gudang unit, lewat surat jalan.
 *
 * Aturan:
 * - Surat jalan dibuat dan langsung dikirim oleh admin koperasi induk (izin distribusi.kelola).
 *   Saat dikirim, stok keluar dari gudang induk memakai batch paling cepat kedaluwarsa lebih dulu (FEFO).
 * - Tanggal kedaluwarsa ikut berpindah: gudang unit menerima batch dengan kode dan tanggal yang sama.
 * - Unit menerima lewat izin stok.terima di unit tujuan. Surat jalan hanya bisa diterima sekali.
 */
class DistribusiService
{
    public function __construct(private AccessChecker $access, private StockService $stok)
    {
    }

    /**
     * @param array<int, array{product_id: string, quantity: float|int}> $barang
     */
    public function buatDanKirim(User $pengirim, string $connection, string $cooperativeId, string $dariGudang, string $keGudang, array $barang): string
    {
        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $connection, $cooperativeId, $dariGudang, $keGudang, $barang, $pengirim) {
            $this->periksaIzinKoperasi($pengirim, $db, $cooperativeId);

            $asal = $db->table('warehouses')
                ->where('id', $dariGudang)
                ->where('cooperative_id', $cooperativeId)
                ->whereNull('cooperative_unit_id')
                ->exists();

            if (! $asal) {
                throw new InvalidArgumentException('Surat jalan hanya bisa dikirim dari gudang koperasi induk.');
            }

            $tujuan = $db->table('warehouses')
                ->where('id', $keGudang)
                ->where('cooperative_id', $cooperativeId)
                ->whereNotNull('cooperative_unit_id')
                ->exists();

            if (! $tujuan) {
                throw new InvalidArgumentException('Tujuan surat jalan harus gudang unit di koperasi ini.');
            }

            if ($barang === []) {
                throw new InvalidArgumentException('Daftar barang surat jalan kosong.');
            }

            $id = (string) Str::uuid();

            $db->table('delivery_notes')->insert([
                'id' => $id,
                'cooperative_id' => $cooperativeId,
                'from_warehouse_id' => $dariGudang,
                'to_warehouse_id' => $keGudang,
                'status' => 'dikirim',
                'shipped_by' => $pengirim->id,
                'shipped_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($barang as $item) {
                $jumlah = (float) ($item['quantity'] ?? 0);

                if ($jumlah <= 0) {
                    throw new InvalidArgumentException('Jumlah kirim harus lebih dari nol.');
                }

                $produkMilikKoperasi = $db->table('products')
                    ->where('id', $item['product_id'])
                    ->where('cooperative_id', $cooperativeId)
                    ->exists();

                if (! $produkMilikKoperasi) {
                    throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
                }

                foreach ($this->stok->alokasiFefo($connection, $cooperativeId, $dariGudang, $item['product_id'], $jumlah) as $bagian) {
                    $this->stok->catat($connection, $cooperativeId, $dariGudang, $item['product_id'], -$bagian['quantity'], 'keluar', "SJ:{$id}", $bagian['batch_id']);

                    $db->table('delivery_note_items')->insert([
                        'delivery_note_id' => $id,
                        'product_id' => $item['product_id'],
                        'batch_id' => $bagian['batch_id'],
                        'quantity' => $bagian['quantity'],
                        'received_batch_id' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            return $id;
        });
    }

    public function terimaSuratJalan(User $penerima, string $connection, string $cooperativeId, string $suratJalanId): void
    {
        $db = DB::connection($connection);

        $db->transaction(function () use ($db, $connection, $cooperativeId, $suratJalanId, $penerima) {
            $surat = $db->table('delivery_notes')
                ->where('id', $suratJalanId)
                ->where('cooperative_id', $cooperativeId)
                ->lockForUpdate()
                ->first();

            if ($surat === null) {
                throw new InvalidArgumentException('Surat jalan tidak ditemukan di koperasi ini.');
            }

            if ($surat->status !== 'dikirim') {
                throw new InvalidArgumentException('Surat jalan ini sudah diterima.');
            }

            $gudangTujuan = $db->table('warehouses')->where('id', $surat->to_warehouse_id)->first();
            $organisasiUnit = $db->table('cooperative_units')->where('id', $gudangTujuan->cooperative_unit_id)->value('organization_id');

            if (! $this->access->can($penerima, 'stok.terima', 'organization', $organisasiUnit)) {
                throw new AuthorizationException('Akun ini tidak memiliki izin menerima barang di unit tersebut.');
            }

            $barang = $db->table('delivery_note_items')->where('delivery_note_id', $suratJalanId)->get();

            foreach ($barang as $item) {
                $batchTujuan = null;

                if ($item->batch_id !== null) {
                    $batchAsal = $db->table('stock_batches')->where('id', $item->batch_id)->first();

                    $batchTujuan = $this->stok->batchUntuk(
                        $connection,
                        $cooperativeId,
                        $surat->to_warehouse_id,
                        $item->product_id,
                        $batchAsal->batch_code,
                        $batchAsal->expiry_date
                    );
                }

                $this->stok->catat($connection, $cooperativeId, $surat->to_warehouse_id, $item->product_id, (float) $item->quantity, 'masuk', "SJ:{$suratJalanId}", $batchTujuan);

                $db->table('delivery_note_items')
                    ->where('id', $item->id)
                    ->update(['received_batch_id' => $batchTujuan, 'updated_at' => now()]);
            }

            $db->table('delivery_notes')
                ->where('id', $suratJalanId)
                ->update([
                    'status' => 'diterima',
                    'received_by' => $penerima->id,
                    'received_at' => now(),
                    'updated_at' => now(),
                ]);
        });
    }

    private function periksaIzinKoperasi(User $pengguna, Connection $db, string $cooperativeId): void
    {
        $organisasi = $db->table('cooperatives')->where('id', $cooperativeId)->value('organization_id');

        if ($organisasi === null) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan.');
        }

        if (! $this->access->can($pengguna, 'distribusi.kelola', 'organization', $organisasi)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin distribusi di koperasi ini.');
        }
    }
}
