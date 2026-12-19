<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Mencatat tindakan sensitif ke tabel audit_log. Rincian yang dicatat hanya berupa identitas dan angka,
 * tidak pernah berisi kata sandi, kunci privat, atau token asli.
 */
class AuditService
{
    private const KONEKSI = 'kopdes_national';

    /**
     * @param  array<string, mixed>  $rincian
     */
    public function catat(?int $pelakuId, string $aksi, ?string $tipeTarget, ?string $idTarget, array $rincian = []): void
    {
        DB::connection(self::KONEKSI)->table('audit_log')->insert([
            'pelaku_user_id' => $pelakuId,
            'aksi' => $aksi,
            'tipe_target' => $tipeTarget,
            'id_target' => $idTarget,
            'rincian' => $rincian === [] ? null : json_encode($rincian, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }
}
