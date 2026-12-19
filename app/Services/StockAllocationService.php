<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Jatah stok unit dan permintaan kenaikannya, di satu database regional.
 *
 * Aturan yang disepakati:
 * - Koperasi induk menetapkan batas tertinggi (ceiling) jatah setiap unit per produk.
 * - Unit mengajukan kenaikan jatah. Pengajuan hanya bisa dibuat jika hasilnya tidak melewati batas.
 * - Kenaikan baru berlaku setelah atasannya (koperasi induk) menyetujui.
 * - Pusat hanya melihat data; pusat tidak mengubah stok unit secara langsung.
 * - Semua aturan ini sama saat online maupun offline. Saat offline, pengajuan menunggu keputusan.
 *
 * Izin diperiksa lewat AccessChecker terhadap organisasi koperasi atau unit yang relevan.
 */
class StockAllocationService
{
    private const NATIONAL = 'kopdes_national';

    public function __construct(private AccessChecker $access)
    {
    }

    public function tetapkanBatas(User $pemberi, string $connection, string $cooperativeId, string $unitId, string $productId, float $batas): void
    {
        $db = DB::connection($connection);

        [$koperasi] = $this->ambilKoperasiDanUnit($db, $cooperativeId, $unitId);
        $this->wajibIzin($pemberi, 'batas.tetapkan', $koperasi->organization_id);

        if ($batas < 0) {
            throw new InvalidArgumentException('Batas tidak boleh negatif.');
        }

        if (! $db->table('products')->where('id', $productId)->where('cooperative_id', $cooperativeId)->exists()) {
            throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
        }

        $alokasi = $this->ambilAtauBuatAlokasi($db, $cooperativeId, $unitId, $productId);

        if ($batas < (float) $alokasi->allocated_quantity) {
            throw new InvalidArgumentException('Batas tidak boleh lebih kecil dari jatah yang sudah berjalan.');
        }

        $db->table('stock_allocations')->where('id', $alokasi->id)->update([
            'ceiling_quantity' => $batas,
            'updated_at' => now(),
        ]);
    }

    public function ajukanKenaikan(User $pengaju, string $connection, string $cooperativeId, string $unitId, string $productId, float $tambahan): string
    {
        $db = DB::connection($connection);

        [, $unit] = $this->ambilKoperasiDanUnit($db, $cooperativeId, $unitId);
        $this->wajibIzin($pengaju, 'stok.ajukan_kenaikan_jatah', $unit->organization_id);

        if ($tambahan <= 0) {
            throw new InvalidArgumentException('Jumlah kenaikan harus lebih dari nol.');
        }

        $alokasi = $db->table('stock_allocations')
            ->where('cooperative_unit_id', $unitId)
            ->where('product_id', $productId)
            ->first();

        if ($alokasi === null) {
            throw new InvalidArgumentException('Batas untuk produk ini belum ditetapkan koperasi induk.');
        }

        if ((float) $alokasi->allocated_quantity + $tambahan > (float) $alokasi->ceiling_quantity) {
            throw new InvalidArgumentException('Pengajuan melebihi batas yang ditetapkan koperasi induk.');
        }

        $id = (string) Str::uuid();

        $db->table('approval_requests')->insert([
            'id' => $id,
            'cooperative_id' => $cooperativeId,
            'type' => 'kenaikan_jatah',
            'payload' => json_encode([
                'cooperative_unit_id' => $unitId,
                'product_id' => $productId,
                'tambahan' => $tambahan,
            ]),
            'status' => 'pending',
            'requested_by' => $pengaju->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function putuskan(User $pemutus, string $connection, string $idPengajuan, bool $setuju): void
    {
        $db = DB::connection($connection);

        $pengajuan = $db->table('approval_requests')->where('id', $idPengajuan)->first();

        if ($pengajuan === null) {
            throw new InvalidArgumentException('Pengajuan tidak ditemukan.');
        }

        if ($pengajuan->status !== 'pending') {
            throw new InvalidArgumentException('Pengajuan ini sudah diputuskan sebelumnya.');
        }

        $koperasi = $db->table('cooperatives')->where('id', $pengajuan->cooperative_id)->first();
        $this->wajibIzin($pemutus, 'stok.setujui_kenaikan_jatah', $koperasi->organization_id);

        $muatan = json_decode($pengajuan->payload, true);

        $db->transaction(function () use ($db, $idPengajuan, $pemutus, $setuju, $muatan, $pengajuan) {
            if ($setuju) {
                $alokasi = $db->table('stock_allocations')
                    ->where('cooperative_unit_id', $muatan['cooperative_unit_id'])
                    ->where('product_id', $muatan['product_id'])
                    ->lockForUpdate()
                    ->first();

                if ($alokasi === null) {
                    throw new InvalidArgumentException('Batas untuk produk ini sudah tidak ada.');
                }

                $baru = (float) $alokasi->allocated_quantity + (float) $muatan['tambahan'];

                if ($baru > (float) $alokasi->ceiling_quantity) {
                    throw new InvalidArgumentException('Persetujuan akan melewati batas yang berlaku sekarang.');
                }

                $db->table('stock_allocations')->where('id', $alokasi->id)->update([
                    'allocated_quantity' => $baru,
                    'updated_at' => now(),
                ]);
            }

            $db->table('approval_requests')->where('id', $idPengajuan)->update([
                'status' => $setuju ? 'disetujui' : 'ditolak',
                'decided_by' => $pemutus->id,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * @return array{0: object, 1: object} koperasi dan unit, keduanya harus cocok satu sama lain
     */
    private function ambilKoperasiDanUnit(Connection $db, string $cooperativeId, string $unitId): array
    {
        $koperasi = $db->table('cooperatives')->where('id', $cooperativeId)->first();

        if ($koperasi === null) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan.');
        }

        $unit = $db->table('cooperative_units')
            ->where('id', $unitId)
            ->where('cooperative_id', $cooperativeId)
            ->first();

        if ($unit === null) {
            throw new InvalidArgumentException('Unit tidak berada di bawah koperasi ini.');
        }

        return [$koperasi, $unit];
    }

    private function ambilAtauBuatAlokasi(Connection $db, string $cooperativeId, string $unitId, string $productId): object
    {
        $alokasi = $db->table('stock_allocations')
            ->where('cooperative_unit_id', $unitId)
            ->where('product_id', $productId)
            ->first();

        if ($alokasi === null) {
            $id = $db->table('stock_allocations')->insertGetId([
                'cooperative_id' => $cooperativeId,
                'cooperative_unit_id' => $unitId,
                'product_id' => $productId,
                'allocated_quantity' => 0,
                'ceiling_quantity' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $alokasi = $db->table('stock_allocations')->where('id', $id)->first();
        }

        return $alokasi;
    }

    private function wajibIzin(User $user, string $izin, string $organisasiId): void
    {
        if (! $this->access->can($user, $izin, 'organization', $organisasiId)) {
            throw new AuthorizationException("Akun ini tidak memiliki izin {$izin} untuk organisasi tersebut.");
        }
    }
}
