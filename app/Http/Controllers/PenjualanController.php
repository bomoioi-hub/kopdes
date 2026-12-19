<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\KonteksKoperasiService;
use App\Services\SaleReturnService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar daftar penjualan, retur sebagian, dan pembatalan.
 *
 * Admin unit (penjualan.retur) melihat penjualan unitnya dan mencatat retur sebagian dengan alasan. Koperasi induk
 * (penjualan.batalkan) melihat penjualan seluruh unit dan bisa membatalkan sisa transaksi. Kasir tidak bisa membatalkan
 * penjualannya sendiri. Penjualan tidak pernah dihapus; semua aturan dijalankan SaleReturnService.
 */
class PenjualanController extends Controller
{
    use MemilihOrganisasi;

    public const STATUS = [
        'selesai' => ['Selesai', 'bg-success'],
        'retur_sebagian' => ['Retur sebagian', 'bg-warning text-dark'],
        'dibatalkan' => ['Dibatalkan', 'bg-secondary'],
    ];

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private SaleReturnService $retur,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['penjualan.retur', 'penjualan.batalkan'], 'Penjualan & Retur', 'penjualan.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        [$k, $peran] = $this->konteksPenjualan($request, $organisasi);

        $data = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
        ]);

        $sampai = $data['sampai'] ?? now()->toDateString();
        $dari = $data['dari'] ?? Carbon::parse($sampai)->subDays(6)->toDateString();

        $penjualan = $this->queryPenjualan($k)
            ->whereRaw('DATE(COALESCE(s.waktu_transaksi, s.created_at)) BETWEEN ? AND ?', [$dari, $sampai])
            ->orderByDesc(DB::raw('COALESCE(s.waktu_transaksi, s.created_at)'))
            ->limit(300)
            ->get();

        $kasir = DB::connection('kopdes_national')->table('users')->whereIn('id', $penjualan->pluck('cashier_user_id')->unique())->pluck('name', 'id');

        return view('penjualan.daftar', [
            'organisasi' => $k->organisasi,
            'peran' => $peran,
            'penjualan' => $penjualan,
            'kasir' => $kasir,
            'status' => self::STATUS,
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
    }

    public function tampil(Request $request, string $organisasi, string $penjualan): View
    {
        [$k, $peran] = $this->konteksPenjualan($request, $organisasi);
        $data = $this->queryPenjualan($k)->where('s.id', $penjualan)->first();
        abort_if($data === null, 404);

        $db = DB::connection($k->koneksi);
        $riwayat = $db->table('sale_returns')->where('sale_id', $penjualan)->orderBy('created_at')->get(['type', 'reason', 'processed_by', 'total_refund', 'created_at']);
        $nama = DB::connection('kopdes_national')->table('users')
            ->whereIn('id', $riwayat->pluck('processed_by')->push($data->cashier_user_id)->unique())
            ->pluck('name', 'id');

        return view('penjualan.tampil', [
            'organisasi' => $k->organisasi,
            'peran' => $peran,
            'penjualan' => $data,
            'status' => self::STATUS,
            'nama' => $nama,
            'riwayat' => $riwayat,
            'barang' => $db->table('sale_items as i')
                ->join('products as p', 'p.id', '=', 'i.product_id')
                ->where('i.sale_id', $penjualan)
                ->orderBy('i.id')
                ->select('i.id', 'p.code', 'p.name', 'i.quantity', 'i.unit_price', 'i.line_total',
                    DB::raw('(SELECT COALESCE(SUM(r.quantity), 0) FROM sale_return_items r WHERE r.sale_item_id = i.id) as diretur'))
                ->get(),
        ]);
    }

    public function simpanRetur(Request $request, string $organisasi, string $penjualan): RedirectResponse
    {
        [$k, $peran] = $this->konteksPenjualan($request, $organisasi);
        abort_unless($peran === 'unit', 403);
        abort_if($this->queryPenjualan($k)->where('s.id', $penjualan)->doesntExist(), 404);

        $data = $request->validate([
            'retur' => ['required', 'array'],
            'retur.*' => ['nullable', 'numeric', 'min:0'],
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        $barang = [];
        foreach ($data['retur'] as $idBaris => $jumlah) {
            if ((float) $jumlah > 0) {
                $barang[(int) $idBaris] = (float) $jumlah;
            }
        }

        if ($barang === []) {
            return back()->withErrors(['retur' => 'Isi jumlah retur untuk sedikitnya satu barang.'])->withInput();
        }

        try {
            $this->retur->retur($request->user(), $k->koneksi, $k->koperasiId, $penjualan, $barang, $data['alasan']);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['retur' => $e->getMessage()])->withInput();
        }

        return redirect()->route('penjualan.tampil', [$organisasi, $penjualan])->with('sukses', 'Retur dicatat. Barang kembali ke stok gudang unit dan pengembalian uang tercatat di jurnal.');
    }

    public function batal(Request $request, string $organisasi, string $penjualan): RedirectResponse
    {
        [$k, $peran] = $this->konteksPenjualan($request, $organisasi);
        abort_unless($peran === 'induk', 403);
        abort_if($this->queryPenjualan($k)->where('s.id', $penjualan)->doesntExist(), 404);

        $data = $request->validate(['alasan' => ['required', 'string', 'max:255']]);

        try {
            $this->retur->batalkan($request->user(), $k->koneksi, $k->koperasiId, $penjualan, $data['alasan']);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['batal' => $e->getMessage()])->withInput();
        }

        return redirect()->route('penjualan.tampil', [$organisasi, $penjualan])->with('sukses', 'Penjualan dibatalkan. Sisa barang kembali ke stok gudang unit.');
    }

    /**
     * @return array{0: object, 1: 'induk'|'unit'}
     */
    private function konteksPenjualan(Request $request, string $organisasi): array
    {
        $tipe = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('type');
        abort_unless(in_array($tipe, ['kopdes_induk', 'kopdes_unit'], true), 404);

        $k = $this->konteks->untuk($organisasi, $tipe);
        $izin = $tipe === 'kopdes_induk' ? 'penjualan.batalkan' : 'penjualan.retur';

        abort_unless($this->access->can($request->user(), $izin, 'organization', $organisasi), 403, 'Akun ini tidak memiliki izin retur atau pembatalan di organisasi ini.');

        return [$k, $tipe === 'kopdes_induk' ? 'induk' : 'unit'];
    }

    private function queryPenjualan(object $k)
    {
        $q = DB::connection($k->koneksi)->table('sales as s')
            ->join('cooperative_units as u', 'u.id', '=', 's.cooperative_unit_id')
            ->where('s.cooperative_id', $k->koperasiId)
            ->select('s.id', 's.status', 's.subtotal', 's.discount', 's.tax', 's.total', 's.cashier_user_id', 'u.name as unit',
                DB::raw('COALESCE(s.waktu_transaksi, s.created_at) as waktu'),
                DB::raw('(SELECT COUNT(*) FROM sale_items WHERE sale_id = s.id) as jumlah_barang'));

        if ($k->unitId !== null) {
            $q->where('s.cooperative_unit_id', $k->unitId);
        }

        return $q;
    }
}
