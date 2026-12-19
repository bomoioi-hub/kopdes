<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\DistribusiService;
use App\Services\KonteksKoperasiService;
use App\Services\StockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar distribusi barang dari gudang koperasi induk ke gudang unit.
 *
 * Koperasi induk (izin distribusi.kelola) membuat dan mengirim surat jalan. Unit (izin stok.terima) melihat
 * surat jalan yang ditujukan kepadanya dan mencatat penerimaannya. Stok baru bertambah di gudang unit setelah
 * diterima. Semua aturan dijalankan DistribusiService.
 */
class DistribusiController extends Controller
{
    use MemilihOrganisasi;

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private DistribusiService $distribusi,
        private StockService $stok,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['distribusi.kelola', 'stok.terima'], 'Distribusi', 'distribusi.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        [$k, $peran] = $this->konteksDistribusi($request, $organisasi);
        $db = DB::connection($k->koneksi);

        $surat = $this->querySurat($k)
            ->orderByDesc('dn.shipped_at')
            ->limit(100)
            ->get();

        if ($peran === 'unit') {
            return view('distribusi.unit', ['organisasi' => $k->organisasi, 'surat' => $surat]);
        }

        $gudangInduk = $db->table('warehouses')->where('cooperative_id', $k->koperasiId)->whereNull('cooperative_unit_id')->orderBy('name')->get(['id', 'name']);
        $produk = $db->table('products')->where('cooperative_id', $k->koperasiId)->where('status', 'aktif')->orderBy('code')->get(['id', 'code', 'name']);

        $stok = [];
        foreach ($produk as $p) {
            foreach ($gudangInduk as $g) {
                $stok[$p->id][$g->id] = $this->stok->saldo($k->koneksi, $g->id, $p->id);
            }
        }

        return view('distribusi.induk', [
            'organisasi' => $k->organisasi,
            'surat' => $surat,
            'gudangInduk' => $gudangInduk,
            'gudangUnit' => $db->table('warehouses as w')
                ->join('cooperative_units as u', 'u.id', '=', 'w.cooperative_unit_id')
                ->where('w.cooperative_id', $k->koperasiId)
                ->orderBy('u.name')
                ->get(['w.id', 'w.name', 'u.name as unit']),
            'produk' => $produk,
            'stok' => $stok,
        ]);
    }

    public function kirim(Request $request, string $organisasi): RedirectResponse
    {
        [$k, $peran] = $this->konteksDistribusi($request, $organisasi);
        abort_unless($peran === 'induk', 403);

        $data = $request->validate([
            'dari_gudang' => ['required', 'uuid'],
            'ke_gudang' => ['required', 'uuid'],
            'barang' => ['required', 'array'],
            'barang.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $barang = [];
        foreach ($data['barang'] as $produk => $jumlah) {
            if ((float) $jumlah > 0) {
                $barang[] = ['product_id' => (string) $produk, 'quantity' => (float) $jumlah];
            }
        }

        if ($barang === []) {
            return back()->withErrors(['kirim' => 'Isi jumlah kirim untuk sedikitnya satu barang.'])->withInput();
        }

        try {
            $id = $this->distribusi->buatDanKirim($request->user(), $k->koneksi, $k->koperasiId, $data['dari_gudang'], $data['ke_gudang'], $barang);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['kirim' => $e->getMessage()])->withInput();
        }

        return redirect()->route('distribusi.tampil', [$organisasi, $id])->with('sukses', 'Surat jalan dibuat dan barang dikeluarkan dari gudang induk. Stok unit bertambah setelah unit mencatat penerimaan.');
    }

    public function tampil(Request $request, string $organisasi, string $surat): View
    {
        [$k, $peran] = $this->konteksDistribusi($request, $organisasi);
        $data = $this->querySurat($k)->where('dn.id', $surat)->first();
        abort_if($data === null, 404);

        return view('distribusi.tampil', [
            'organisasi' => $k->organisasi,
            'peran' => $peran,
            'surat' => $data,
            'barang' => DB::connection($k->koneksi)->table('delivery_note_items as i')
                ->join('products as p', 'p.id', '=', 'i.product_id')
                ->leftJoin('stock_batches as b', 'b.id', '=', 'i.batch_id')
                ->where('i.delivery_note_id', $surat)
                ->orderBy('p.code')
                ->get(['p.code', 'p.name', 'b.batch_code', 'b.expiry_date', 'i.quantity']),
        ]);
    }

    public function terima(Request $request, string $organisasi, string $surat): RedirectResponse
    {
        [$k, $peran] = $this->konteksDistribusi($request, $organisasi);
        abort_unless($peran === 'unit', 403);
        abort_if($this->querySurat($k)->where('dn.id', $surat)->doesntExist(), 404);

        try {
            $this->distribusi->terimaSuratJalan($request->user(), $k->koneksi, $k->koperasiId, $surat);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['terima' => $e->getMessage()]);
        }

        return redirect()->route('distribusi.tampil', [$organisasi, $surat])->with('sukses', 'Penerimaan dicatat. Stok gudang unit sudah bertambah.');
    }

    /**
     * @return array{0: object, 1: 'induk'|'unit'}
     */
    private function konteksDistribusi(Request $request, string $organisasi): array
    {
        $tipe = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('type');
        abort_unless(in_array($tipe, ['kopdes_induk', 'kopdes_unit'], true), 404);

        $k = $this->konteks->untuk($organisasi, $tipe);
        $izin = $tipe === 'kopdes_induk' ? 'distribusi.kelola' : 'stok.terima';

        abort_unless($this->access->can($request->user(), $izin, 'organization', $organisasi), 403, 'Akun ini tidak memiliki izin distribusi di organisasi ini.');

        return [$k, $tipe === 'kopdes_induk' ? 'induk' : 'unit'];
    }

    /**
     * Surat jalan yang boleh dilihat dari organisasi ini: seluruh surat jalan koperasi untuk induk,
     * atau hanya yang ditujukan ke gudang unit tersebut untuk unit.
     */
    private function querySurat(object $k)
    {
        $q = DB::connection($k->koneksi)->table('delivery_notes as dn')
            ->join('warehouses as asal', 'asal.id', '=', 'dn.from_warehouse_id')
            ->join('warehouses as tujuan', 'tujuan.id', '=', 'dn.to_warehouse_id')
            ->join('cooperative_units as u', 'u.id', '=', 'tujuan.cooperative_unit_id')
            ->where('dn.cooperative_id', $k->koperasiId)
            ->select(
                'dn.id', 'dn.status', 'dn.shipped_at', 'dn.received_at',
                'asal.name as dari', 'tujuan.name as ke', 'u.name as unit',
                DB::raw('(SELECT COUNT(DISTINCT product_id) FROM delivery_note_items WHERE delivery_note_id = dn.id) as jenis_barang'),
            );

        if ($k->unitId !== null) {
            $q->where('tujuan.cooperative_unit_id', $k->unitId);
        }

        return $q;
    }
}
