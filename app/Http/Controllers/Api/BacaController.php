<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccessChecker;
use App\Services\RegionalDatabaseManager;
use App\Services\StockService;
use Carbon\Carbon;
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

    /**
     * Ringkasan penjualan per periode untuk satu unit. Penjualan dihitung menurut waktu transaksi asli, dan
     * pengembalian dana menurut tanggal pengembalian dicatat. Rentang dibatasi satu tahun.
     */
    public function penjualan(Request $request, string $organisasi): JsonResponse
    {
        $data = $request->validate([
            'dari' => ['required', 'date_format:Y-m-d'],
            'sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:dari'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $org = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->first(['id', 'type', 'province_code']);

        if ($org === null) {
            return response()->json(['pesan' => 'Organisasi tidak ditemukan.'], 404);
        }

        if (! $this->access->can($user, 'unit.lihat', 'organization', $organisasi)) {
            return response()->json(['pesan' => 'Token ini tidak memiliki izin melihat penjualan organisasi tersebut.'], 403);
        }

        if ($org->type !== 'kopdes_unit') {
            return response()->json(['pesan' => 'Ringkasan penjualan hanya tersedia per unit.'], 422);
        }

        $mulai = Carbon::parse($data['dari'])->startOfDay();
        $selesai = Carbon::parse($data['sampai'])->addDay()->startOfDay();

        if ($mulai->diffInDays($selesai) > 366) {
            return response()->json(['pesan' => 'Rentang tanggal maksimal satu tahun.'], 422);
        }

        try {
            $koneksi = $this->regional->connectionFor($org->province_code);
        } catch (Throwable) {
            return response()->json(['pesan' => 'Database regional tidak dapat dihubungi. Coba lagi nanti.'], 503);
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->first(['id']);

        if ($unit === null) {
            return response()->json(['pesan' => 'Unit belum terdaftar di database regional.'], 404);
        }

        $db = DB::connection($koneksi);
        $waktu = 'COALESCE(waktu_transaksi, created_at)';

        $penjualan = $db->table('sales')
            ->where('cooperative_unit_id', $unit->id)
            ->whereRaw("{$waktu} >= ? AND {$waktu} < ?", [$mulai, $selesai])
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(subtotal),0) as subtotal, COALESCE(SUM(discount),0) as diskon, COALESCE(SUM(tax),0) as pajak, COALESCE(SUM(total),0) as total')
            ->first();

        $perHari = $db->table('sales')
            ->where('cooperative_unit_id', $unit->id)
            ->whereRaw("{$waktu} >= ? AND {$waktu} < ?", [$mulai, $selesai])
            ->selectRaw("DATE({$waktu}) as tanggal, COUNT(*) as jumlah, COALESCE(SUM(total),0) as total")
            ->groupBy('tanggal')
            ->orderBy('tanggal')
            ->get()
            ->map(fn ($h) => ['tanggal' => $h->tanggal, 'jumlah' => (int) $h->jumlah, 'total' => (float) $h->total]);

        $pengembalian = $db->table('sale_returns as r')
            ->join('sales as s', 's.id', '=', 'r.sale_id')
            ->where('s.cooperative_unit_id', $unit->id)
            ->where('r.created_at', '>=', $mulai)
            ->where('r.created_at', '<', $selesai)
            ->selectRaw('r.type as tipe, COUNT(*) as jumlah, COALESCE(SUM(r.total_refund),0) as total')
            ->groupBy('r.type')
            ->get()
            ->map(fn ($p) => ['tipe' => $p->tipe, 'jumlah' => (int) $p->jumlah, 'total' => (float) $p->total]);

        $totalPengembalian = (float) $pengembalian->sum('total');
        $totalPenjualan = (float) $penjualan->total;

        return response()->json(['data' => [
            'organisasi' => $organisasi,
            'dari' => $data['dari'],
            'sampai' => $data['sampai'],
            'jumlah_transaksi' => (int) $penjualan->jumlah,
            'subtotal' => (float) $penjualan->subtotal,
            'diskon' => (float) $penjualan->diskon,
            'pajak' => (float) $penjualan->pajak,
            'total_penjualan' => $totalPenjualan,
            'pengembalian' => $pengembalian,
            'total_pengembalian' => $totalPengembalian,
            'penjualan_bersih' => round($totalPenjualan - $totalPengembalian, 2),
            'per_hari' => $perHari,
            'catatan' => 'Penjualan dihitung menurut waktu transaksi asli, termasuk penjualan offline yang disinkronkan belakangan. Pengembalian dihitung pada tanggal pengembalian dicatat, sehingga pembatalan di periode lain tidak mengubah periode ini.',
        ]]);
    }
}
