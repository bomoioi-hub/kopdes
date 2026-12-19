<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\KonteksKoperasiService;
use App\Services\PengadaanService;
use App\Services\ProductCatalogService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar pengadaan koperasi induk: pemasok, pesanan pembelian, penerimaan barang ke gudang induk, dan pembatalan.
 *
 * Hanya akun dengan izin pengadaan.kelola di koperasi induk yang bisa membuka layar ini. Pembuatan pesanan,
 * penerimaan, dan pembatalan dijalankan PengadaanService, yang juga memeriksa izin yang sama.
 */
class PengadaanController extends Controller
{
    use MemilihOrganisasi;

    public const STATUS = [
        'dipesan' => ['Dipesan', 'bg-primary'],
        'sebagian' => ['Diterima sebagian', 'bg-warning text-dark'],
        'diterima' => ['Diterima', 'bg-success'],
        'dibatalkan' => ['Dibatalkan', 'bg-secondary'],
    ];

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private PengadaanService $pengadaan,
        private ProductCatalogService $katalog,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['pengadaan.kelola'], 'Pengadaan', 'pengadaan.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        $k = $this->konteksInduk($request, $organisasi);
        $db = DB::connection($k->koneksi);

        $pesanan = $db->table('purchase_orders as po')
            ->join('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->leftJoin('purchase_order_items as i', 'i.purchase_order_id', '=', 'po.id')
            ->where('po.cooperative_id', $k->koperasiId)
            ->groupBy('po.id', 'po.status', 'po.created_at', 's.name')
            ->orderByDesc('po.created_at')
            ->select(
                'po.id', 'po.status', 'po.created_at', 's.name as pemasok',
                DB::raw('COUNT(i.id) as jumlah_barang'),
                DB::raw('COALESCE(SUM(i.quantity_ordered * i.unit_cost), 0) as nilai'),
            )
            ->limit(100)
            ->get();

        return view('pengadaan.daftar', [
            'organisasi' => $k->organisasi,
            'pesanan' => $pesanan,
            'status' => self::STATUS,
            'pemasok' => $db->table('suppliers')->where('cooperative_id', $k->koperasiId)->where('status', 'aktif')->orderBy('name')->get(['id', 'name', 'phone']),
            'produk' => $db->table('products')->where('cooperative_id', $k->koperasiId)->where('status', 'aktif')->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function simpan(Request $request, string $organisasi): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);

        $data = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'barang' => ['required', 'array'],
            'barang.*.jumlah' => ['nullable', 'numeric', 'min:0'],
            'barang.*.harga' => ['nullable', 'numeric', 'min:0'],
        ]);

        $barang = [];
        foreach ($data['barang'] as $produk => $baris) {
            if ((float) ($baris['jumlah'] ?? 0) > 0) {
                $barang[] = ['product_id' => (string) $produk, 'quantity' => (float) $baris['jumlah'], 'unit_cost' => (float) ($baris['harga'] ?? 0)];
            }
        }

        if ($barang === []) {
            return back()->withErrors(['pesanan' => 'Isi jumlah pesanan untuk sedikitnya satu barang.'])->withInput();
        }

        try {
            $id = $this->pengadaan->buatPesanan($request->user(), $k->koneksi, $k->koperasiId, $data['supplier_id'], $barang);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['pesanan' => $e->getMessage()])->withInput();
        }

        return redirect()->route('pengadaan.tampil', [$organisasi, $id])->with('sukses', 'Pesanan pembelian berhasil dibuat.');
    }

    public function simpanPemasok(Request $request, string $organisasi): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'telepon' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $this->katalog->tambahPemasok($k->koneksi, $k->koperasiId, trim($data['nama']), $data['telepon'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['pemasok' => $e->getMessage()])->withInput();
        }

        return redirect()->route('pengadaan.daftar', $organisasi)->with('sukses', 'Pemasok berhasil ditambahkan.');
    }

    public function tampil(Request $request, string $organisasi, string $pesanan): View
    {
        $k = $this->konteksInduk($request, $organisasi);
        $db = DB::connection($k->koneksi);
        $po = $this->pesananDiKoperasi($k, $pesanan);

        $gudang = $db->table('warehouses')
            ->where('cooperative_id', $k->koperasiId)
            ->whereNull('cooperative_unit_id')
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('pengadaan.tampil', [
            'organisasi' => $k->organisasi,
            'pesanan' => $po,
            'status' => self::STATUS,
            'barang' => $db->table('purchase_order_items as i')
                ->join('products as p', 'p.id', '=', 'i.product_id')
                ->where('i.purchase_order_id', $pesanan)
                ->orderBy('p.code')
                ->get(['i.id', 'p.code', 'p.name', 'i.quantity_ordered', 'i.quantity_received', 'i.unit_cost']),
            'gudang' => $gudang,
        ]);
    }

    public function terima(Request $request, string $organisasi, string $pesanan): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);
        $this->pesananDiKoperasi($k, $pesanan);

        $data = $request->validate([
            'gudang_id' => ['required', 'uuid'],
            'terima' => ['required', 'array'],
            'terima.*.jumlah' => ['nullable', 'numeric', 'min:0'],
            'terima.*.kode_batch' => ['nullable', 'string', 'max:50'],
            'terima.*.kedaluwarsa' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $terima = [];
        foreach ($data['terima'] as $item => $baris) {
            if ((float) ($baris['jumlah'] ?? 0) > 0) {
                $terima[] = [
                    'item_id' => (int) $item,
                    'quantity' => (float) $baris['jumlah'],
                    'kode_batch' => (string) ($baris['kode_batch'] ?? ''),
                    'kedaluwarsa' => $baris['kedaluwarsa'] ?? null,
                ];
            }
        }

        if ($terima === []) {
            return back()->withErrors(['terima' => 'Isi jumlah terima untuk sedikitnya satu barang.'])->withInput();
        }

        try {
            $this->pengadaan->terimaBarang($request->user(), $k->koneksi, $k->koperasiId, $pesanan, $data['gudang_id'], $terima);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['terima' => $e->getMessage()])->withInput();
        }

        return redirect()->route('pengadaan.tampil', [$organisasi, $pesanan])->with('sukses', 'Penerimaan barang berhasil dicatat dan stok gudang induk bertambah.');
    }

    public function batal(Request $request, string $organisasi, string $pesanan): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);
        $this->pesananDiKoperasi($k, $pesanan);

        try {
            $this->pengadaan->batalkanPesanan($request->user(), $k->koneksi, $k->koperasiId, $pesanan);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['batal' => $e->getMessage()]);
        }

        return redirect()->route('pengadaan.tampil', [$organisasi, $pesanan])->with('sukses', 'Pesanan dibatalkan.');
    }

    private function konteksInduk(Request $request, string $organisasi): object
    {
        $k = $this->konteks->untuk($organisasi, 'kopdes_induk');

        abort_unless($this->access->can($request->user(), 'pengadaan.kelola', 'organization', $organisasi), 403, 'Akun ini tidak memiliki izin pengadaan di koperasi ini.');

        return $k;
    }

    private function pesananDiKoperasi(object $k, string $pesanan): object
    {
        $po = DB::connection($k->koneksi)->table('purchase_orders as po')
            ->join('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->where('po.id', $pesanan)
            ->where('po.cooperative_id', $k->koperasiId)
            ->first(['po.id', 'po.status', 'po.created_at', 's.name as pemasok', 's.phone as telepon_pemasok']);

        abort_if($po === null, 404);

        return $po;
    }
}
