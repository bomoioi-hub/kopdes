<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccessChecker;
use App\Services\RegionalDatabaseManager;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Endpoint baca untuk aplikasi terhubung. Setiap permintaan tetap diperiksa dengan AccessChecker, sehingga token
 * hanya membuka organisasi yang boleh dilihat pemiliknya. Data stok dibaca dari database regional yang sama dengan
 * layar web, tanpa jalur baru yang melewati pemeriksaan.
 */
class BacaController extends Controller
{
    public function __construct(
        private AccessChecker $access,
        private RegionalDatabaseManager $regional,
        private StockService $stok,
    ) {
    }

    public function organisasi(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $daftar = DB::connection('kopdes_national')->table('organizations')
            ->whereIn('type', ['kopdes_induk', 'kopdes_unit'])
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'parent_id', 'province_code'])
            ->filter(fn ($o) => $this->access->can($user, 'unit.lihat', 'organization', $o->id))
            ->values()
            ->map(fn ($o) => [
                'id' => $o->id,
                'nama' => $o->name,
                'tipe' => $o->type,
                'induk_id' => $o->parent_id,
                'provinsi' => $o->province_code,
            ]);

        return response()->json(['data' => $daftar]);
    }

    public function stok(Request $request, string $organisasi): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $org = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->first(['id', 'type', 'province_code']);

        if ($org === null) {
            return response()->json(['pesan' => 'Organisasi tidak ditemukan.'], 404);
        }

        if (! $this->access->can($user, 'stok.lihat', 'organization', $organisasi)) {
            return response()->json(['pesan' => 'Token ini tidak memiliki izin melihat stok organisasi tersebut.'], 403);
        }

        if ($org->type !== 'kopdes_unit') {
            return response()->json(['pesan' => 'Stok hanya tersedia per unit. Pilih unit di bawah organisasi ini.'], 422);
        }

        try {
            $koneksi = $this->regional->connectionFor($org->province_code);
        } catch (Throwable) {
            return response()->json(['pesan' => 'Database regional tidak dapat dihubungi. Coba lagi nanti.'], 503);
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->first(['id', 'cooperative_id']);

        if ($unit === null) {
            return response()->json(['pesan' => 'Unit belum terdaftar di database regional.'], 404);
        }

        $gudang = DB::connection($koneksi)->table('warehouses')->where('cooperative_unit_id', $unit->id)->value('id');

        $produk = DB::connection($koneksi)->table('stock_allocations as a')
            ->join('products as p', 'p.id', '=', 'a.product_id')
            ->where('a.cooperative_unit_id', $unit->id)
            ->orderBy('p.name')
            ->get(['p.id', 'p.code', 'p.name', 'a.allocated_quantity', 'a.ceiling_quantity'])
            ->map(fn ($p) => [
                'kode' => $p->code,
                'nama' => $p->name,
                'saldo' => $gudang === null ? 0.0 : $this->stok->saldo($koneksi, $gudang, $p->id),
                'jatah' => (float) $p->allocated_quantity,
                'batas_jatah' => (float) $p->ceiling_quantity,
            ]);

        return response()->json(['data' => ['organisasi' => $organisasi, 'produk' => $produk]]);
    }
}
