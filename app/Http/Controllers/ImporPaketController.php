<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccessChecker;
use App\Services\RegionalDatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/**
 * Daftar paket impor dan tanda terima cetak. Hanya membaca data: paket yang sudah diimpor tidak bisa diubah
 * dari layar ini. Izin mengikuti unit.lihat pada organisasi, sehingga pengurus induk juga bisa melihatnya.
 */
class ImporPaketController extends Controller
{
    public function __construct(private AccessChecker $access, private RegionalDatabaseManager $regional)
    {
    }

    public function index(Request $request, string $organisasi): View
    {
        [$org, $koneksi, $unit] = $this->unitUntuk($request, $organisasi);

        $paket = DB::connection($koneksi)->table('import_packages')
            ->where('cooperative_unit_id', $unit->id)
            ->orderByDesc('diterima_at')
            ->get();

        return view('impor.daftar', ['organisasi' => $organisasi, 'paket' => $paket]);
    }

    public function tandaTerima(Request $request, string $organisasi, string $paket): View
    {
        [$org, $koneksi, $unit] = $this->unitUntuk($request, $organisasi);

        $baris = DB::connection($koneksi)->table('import_packages')
            ->where('id', $paket)
            ->where('cooperative_unit_id', $unit->id)
            ->first();

        abort_if($baris === null, 404);

        $koperasi = DB::connection($koneksi)->table('cooperatives')->where('id', $baris->cooperative_id)->value('name');
        $pengirim = $baris->pengirim_user_id === null ? null : User::on('kopdes_national')->find($baris->pengirim_user_id)?->name;

        $penjualan = DB::connection($koneksi)->table('import_package_sales')
            ->where('package_id', $paket)
            ->orderBy('id')
            ->get()
            ->map(function ($j) {
                $data = json_decode($j->payload, true) ?? [];

                return [
                    'kunci' => $j->idempotency_key,
                    'waktu' => $data['created_at'] ?? '-',
                    'total' => (float) ($data['total'] ?? 0),
                    'bayar' => (float) ($data['paid'] ?? 0),
                    'kembalian' => (float) ($data['change_amount'] ?? 0),
                    'status' => $j->status,
                    'galat' => $j->sync_error,
                ];
            });

        return view('impor.tanda-terima', [
            'paket' => $baris,
            'koperasi' => $koperasi,
            'unit' => $unit->name ?? $org->name,
            'pengirim' => $pengirim,
            'penjualan' => $penjualan,
            'total' => $penjualan->sum('total'),
            'dicetak' => now()->format('d-m-Y H:i'),
        ]);
    }

    /**
     * @return array{0: object, 1: string, 2: object}
     */
    private function unitUntuk(Request $request, string $organisasi): array
    {
        $org = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->first(['id', 'name', 'type', 'province_code']);

        abort_if($org === null, 404);
        abort_unless($this->access->can($request->user(), 'unit.lihat', 'organization', $organisasi), 403);
        abort_unless($org->type === 'kopdes_unit', 404);

        try {
            $koneksi = $this->regional->connectionFor($org->province_code);
        } catch (Throwable) {
            abort(503, 'Database regional tidak dapat dihubungi.');
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->first(['id', 'name']);

        abort_if($unit === null, 404);

        return [$org, $koneksi, $unit];
    }
}
