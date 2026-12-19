<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Membandingkan penjualan di database lokal sebuah unit dengan penjualan unit yang sama di database regional,
 * berdasarkan kunci idempotensi. Layanan ini hanya membaca dan tidak mengubah data apa pun.
 *
 * Hasilnya dibagi menjadi:
 * - cocok: ada di kedua sisi dengan total yang sama.
 * - total_berbeda: ada di kedua sisi, tetapi totalnya tidak sama.
 * - belum_terkirim: ada di lokal dan belum tersinkron, wajar jika koneksi belum tersedia.
 * - hilang_di_pusat: lokal menandai sudah tersinkron, tetapi pusat tidak memilikinya. Ini perlu ditinjau.
 * - hanya_di_pusat: ada di pusat untuk unit ini, tetapi tidak ada di database lokal ini.
 */
class RekonsiliasiService
{
    private const LOCAL_CONNECTION = 'kopdes_local';

    /**
     * @return array{ringkasan: array<string, int>, selisih: array<string, array<int, array<string, mixed>>>}
     */
    public function bandingkan(string $koneksiRegional, string $unitId): array
    {
        $lokal = DB::connection(self::LOCAL_CONNECTION)->table('local_sales')
            ->get(['idempotency_key', 'total', 'synced_at', 'sync_error']);

        $pusat = DB::connection($koneksiRegional)->table('sales')
            ->where('cooperative_unit_id', $unitId)
            ->get(['idempotency_key', 'total'])
            ->mapWithKeys(fn ($jual) => [(string) $jual->idempotency_key => (float) $jual->total]);

        $selisih = [
            'total_berbeda' => [],
            'belum_terkirim' => [],
            'hilang_di_pusat' => [],
            'hanya_di_pusat' => [],
        ];
        $cocok = 0;
        $kunciLokal = [];

        foreach ($lokal as $jual) {
            $kunci = (string) $jual->idempotency_key;
            $kunciLokal[$kunci] = true;

            if ($pusat->has($kunci)) {
                if (abs($pusat[$kunci] - (float) $jual->total) > 0.005) {
                    $selisih['total_berbeda'][] = ['kunci' => $kunci, 'lokal' => (float) $jual->total, 'pusat' => $pusat[$kunci]];
                } else {
                    $cocok++;
                }

                continue;
            }

            if ($jual->synced_at === null) {
                $selisih['belum_terkirim'][] = ['kunci' => $kunci, 'total' => (float) $jual->total, 'alasan' => $jual->sync_error];
            } else {
                $selisih['hilang_di_pusat'][] = ['kunci' => $kunci, 'total' => (float) $jual->total];
            }
        }

        foreach ($pusat->keys() as $kunci) {
            if (! isset($kunciLokal[$kunci])) {
                $selisih['hanya_di_pusat'][] = ['kunci' => $kunci, 'total' => $pusat[$kunci]];
            }
        }

        return [
            'ringkasan' => [
                'cocok' => $cocok,
                'total_berbeda' => count($selisih['total_berbeda']),
                'belum_terkirim' => count($selisih['belum_terkirim']),
                'hilang_di_pusat' => count($selisih['hilang_di_pusat']),
                'hanya_di_pusat' => count($selisih['hanya_di_pusat']),
            ],
            'selisih' => $selisih,
        ];
    }
}
