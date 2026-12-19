<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menerjemahkan id organisasi di database nasional menjadi konteks kerja di database regional:
 * nama koneksi, id koperasi, dan (untuk unit) id unit beserta gudangnya.
 *
 * Dipakai oleh layar web yang menerima id organisasi di alamat halaman. Pemeriksaan izin tetap
 * dilakukan oleh controller dan layanan masing-masing, bukan di sini.
 */
class KonteksKoperasiService
{
    public function __construct(private RegionalDatabaseManager $regional)
    {
    }

    /**
     * @param  'kopdes_induk'|'kopdes_unit'  $tipe  tipe organisasi yang diharapkan
     * @return object{organisasi: object, koneksi: string, koperasiId: string, unitId: ?string}
     */
    public function untuk(string $organisasiId, string $tipe): object
    {
        $org = DB::connection('kopdes_national')->table('organizations')
            ->where('id', $organisasiId)
            ->first(['id', 'name', 'type', 'parent_id', 'province_code']);

        abort_if($org === null || $org->type !== $tipe, 404);

        try {
            $koneksi = $this->regional->connectionFor($org->province_code);
        } catch (Throwable $e) {
            Log::warning('Konteks koperasi: database regional tidak dapat dihubungi.', ['error' => $e->getMessage()]);
            abort(503, 'Database regional provinsi ini sedang tidak dapat dihubungi.');
        }

        $db = DB::connection($koneksi);

        if ($tipe === 'kopdes_unit') {
            $unit = $db->table('cooperative_units')->where('organization_id', $organisasiId)->first(['id', 'cooperative_id']);
            abort_if($unit === null, 404, 'Unit ini belum terdaftar di database regional.');

            return (object) ['organisasi' => $org, 'koneksi' => $koneksi, 'koperasiId' => $unit->cooperative_id, 'unitId' => $unit->id];
        }

        $koperasi = $db->table('cooperatives')->where('organization_id', $organisasiId)->value('id');
        abort_if($koperasi === null, 404, 'Koperasi ini belum terdaftar di database regional.');

        return (object) ['organisasi' => $org, 'koneksi' => $koneksi, 'koperasiId' => $koperasi, 'unitId' => null];
    }
}
