<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\KonteksKoperasiService;
use App\Services\StockOpnameService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar stok opname di gudang unit (izin stok.opname).
 *
 * Alurnya: mulai opname di satu gudang unit, isi hitungan fisik (boleh disimpan berkali-kali selama draft), lalu
 * selesaikan. Saat diselesaikan, selisih dihitung terhadap saldo terkini dan dicatat sebagai koreksi stok.
 * Semua aturan dijalankan StockOpnameService.
 */
class StokOpnameController extends Controller
{
    use MemilihOrganisasi;

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private StockOpnameService $opname,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['stok.opname'], 'Stok Opname', 'opname.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        $k = $this->konteksUnit($request, $organisasi);
        $db = DB::connection($k->koneksi);

        return view('opname.daftar', [
            'organisasi' => $k->organisasi,
            'gudang' => $db->table('warehouses')->where('cooperative_unit_id', $k->unitId)->orderBy('name')->get(['id', 'name']),
            'opname' => $db->table('stock_opnames as o')
                ->join('warehouses as w', 'w.id', '=', 'o.warehouse_id')
                ->leftJoin('stock_opname_items as i', 'i.stock_opname_id', '=', 'o.id')
                ->where('w.cooperative_unit_id', $k->unitId)
                ->groupBy('o.id', 'o.status', 'o.created_at', 'o.finalized_at', 'w.name')
                ->orderByDesc('o.created_at')
                ->limit(50)
                ->select(
                    'o.id', 'o.status', 'o.created_at', 'o.finalized_at', 'w.name as gudang',
                    DB::raw('COUNT(i.id) as jumlah_barang'),
                    DB::raw('SUM(CASE WHEN ABS(COALESCE(i.difference, 0)) >= 0.0005 THEN 1 ELSE 0 END) as barang_selisih'),
                )
                ->get(),
        ]);
    }

    public function mulai(Request $request, string $organisasi): RedirectResponse
    {
        $k = $this->konteksUnit($request, $organisasi);
        $data = $request->validate(['gudang_id' => ['required', 'uuid']]);

        abort_if(DB::connection($k->koneksi)->table('warehouses')->where('id', $data['gudang_id'])->where('cooperative_unit_id', $k->unitId)->doesntExist(), 404);

        try {
            $id = $this->opname->mulai($request->user(), $k->koneksi, $k->koperasiId, $data['gudang_id']);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['opname' => $e->getMessage()]);
        }

        return redirect()->route('opname.tampil', [$organisasi, $id])->with('sukses', 'Opname dimulai. Saldo sistem saat ini sudah dicatat untuk setiap barang di gudang.');
    }

    public function tampil(Request $request, string $organisasi, string $opname): View
    {
        $k = $this->konteksUnit($request, $organisasi);
        $data = $this->opnameDiUnit($k, $opname);

        return view('opname.tampil', [
            'organisasi' => $k->organisasi,
            'opname' => $data,
            'barang' => $this->barang($k, $opname),
        ]);
    }

    public function hitung(Request $request, string $organisasi, string $opname): RedirectResponse
    {
        $k = $this->konteksUnit($request, $organisasi);
        $this->opnameDiUnit($k, $opname);

        $data = $request->validate([
            'hitung' => ['required', 'array'],
            'hitung.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);

        $barang = $this->barang($k, $opname)->keyBy('id');
        $tersimpan = 0;

        try {
            DB::connection($k->koneksi)->transaction(function () use ($request, $k, $opname, $data, $barang, &$tersimpan) {
                foreach ($data['hitung'] as $idItem => $jumlah) {
                    if ($jumlah === null || $jumlah === '' || ! $barang->has((int) $idItem)) {
                        continue;
                    }
                    $b = $barang[(int) $idItem];
                    $this->opname->catatHitungan($request->user(), $k->koneksi, $k->koperasiId, $opname, $b->product_id, $b->batch_id, (float) $jumlah);
                    $tersimpan++;
                }
            });
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['opname' => $e->getMessage()])->withInput();
        }

        return redirect()->route('opname.tampil', [$organisasi, $opname])->with('sukses', "Hitungan {$tersimpan} barang tersimpan. Opname masih bisa diubah sampai diselesaikan.");
    }

    public function selesai(Request $request, string $organisasi, string $opname): RedirectResponse
    {
        $k = $this->konteksUnit($request, $organisasi);
        $this->opnameDiUnit($k, $opname);

        try {
            $this->opname->selesaikan($request->user(), $k->koneksi, $k->koperasiId, $opname);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['opname' => $e->getMessage()]);
        }

        return redirect()->route('opname.tampil', [$organisasi, $opname])->with('sukses', 'Opname selesai. Selisih sudah dicatat sebagai koreksi stok.');
    }

    private function konteksUnit(Request $request, string $organisasi): object
    {
        $k = $this->konteks->untuk($organisasi, 'kopdes_unit');

        abort_unless($this->access->can($request->user(), 'stok.opname', 'organization', $organisasi), 403, 'Akun ini tidak memiliki izin stok opname di unit ini.');

        return $k;
    }

    private function opnameDiUnit(object $k, string $opname): object
    {
        $data = DB::connection($k->koneksi)->table('stock_opnames as o')
            ->join('warehouses as w', 'w.id', '=', 'o.warehouse_id')
            ->where('o.id', $opname)
            ->where('w.cooperative_unit_id', $k->unitId)
            ->first(['o.id', 'o.status', 'o.created_at', 'o.finalized_at', 'w.name as gudang']);

        abort_if($data === null, 404);

        return $data;
    }

    private function barang(object $k, string $opname)
    {
        return DB::connection($k->koneksi)->table('stock_opname_items as i')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->leftJoin('stock_batches as b', 'b.id', '=', 'i.batch_id')
            ->where('i.stock_opname_id', $opname)
            ->orderBy('p.code')
            ->orderBy('b.expiry_date')
            ->get(['i.id', 'i.product_id', 'i.batch_id', 'p.code', 'p.name', 'b.batch_code', 'b.expiry_date', 'i.system_quantity', 'i.counted_quantity', 'i.difference']);
    }
}
