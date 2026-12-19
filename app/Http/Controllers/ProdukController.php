<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\AuditService;
use App\Services\KonteksKoperasiService;
use App\Services\ProductCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar produk, kategori, barcode, dan harga jual untuk koperasi induk (izin produk.kelola).
 *
 * ProductCatalogService tidak memeriksa izin sendiri, sehingga seluruh pemeriksaan izin untuk layar ini ada di
 * controller. Harga baru hanya boleh berlaku mulai hari ini atau sesudahnya, supaya riwayat harga tidak ditulis ulang.
 * Unit menerima harga baru setelah memperbarui data dari pusat di layar kasir.
 */
class ProdukController extends Controller
{
    use MemilihOrganisasi;

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private ProductCatalogService $katalog,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['produk.kelola'], 'Produk & Harga', 'produk.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        $k = $this->konteksInduk($request, $organisasi);
        $db = DB::connection($k->koneksi);
        $hariIni = now()->toDateString();

        $produk = $db->table('products as p')
            ->leftJoin('product_categories as c', 'c.id', '=', 'p.product_category_id')
            ->leftJoin('product_units as s', function ($j) {
                $j->on('s.product_id', '=', 'p.id')->where('s.is_base', true);
            })
            ->where('p.cooperative_id', $k->koperasiId)
            ->orderBy('p.code')
            ->get(['p.id', 'p.code', 'p.name', 'p.status', 'c.name as kategori', 's.name as satuan']);

        $harga = [];
        $hargaBerikut = [];
        foreach ($produk as $p) {
            $harga[$p->id] = $db->table('product_prices')->where('product_id', $p->id)->where('effective_from', '<=', $hariIni)
                ->orderByDesc('effective_from')->orderByDesc('id')->value('price');
            $hargaBerikut[$p->id] = $db->table('product_prices')->where('product_id', $p->id)->where('effective_from', '>', $hariIni)
                ->orderBy('effective_from')->orderByDesc('id')->first(['price', 'effective_from']);
        }

        return view('produk.daftar', [
            'organisasi' => $k->organisasi,
            'produk' => $produk,
            'harga' => $harga,
            'hargaBerikut' => $hargaBerikut,
            'kategori' => $db->table('product_categories')->where('cooperative_id', $k->koperasiId)->orderBy('name')->get(['id', 'name']),
            'hariIni' => $hariIni,
        ]);
    }

    public function simpan(Request $request, string $organisasi): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);

        $data = $request->validate([
            'kode' => ['required', 'string', 'max:50'],
            'nama' => ['required', 'string', 'max:150'],
            'kategori_id' => ['nullable', 'integer'],
            'satuan' => ['required', 'string', 'max:20'],
            'harga' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'barcode' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $id = DB::connection($k->koneksi)->transaction(function () use ($k, $data) {
                $id = $this->katalog->tambahProduk($k->koneksi, $k->koperasiId, trim($data['kode']), trim($data['nama']), $data['kategori_id'] ?? null, trim($data['satuan']));
                $this->katalog->tetapkanHarga($k->koneksi, $k->koperasiId, $id, (float) $data['harga'], now()->toDateString());

                if (filled($data['barcode'] ?? null)) {
                    $this->katalog->tambahBarcode($k->koneksi, $k->koperasiId, $id, trim($data['barcode']));
                }

                return $id;
            });
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['produk' => $e->getMessage()])->withInput();
        }

        return redirect()->route('produk.tampil', [$organisasi, $id])->with('sukses', 'Produk baru berhasil ditambahkan dan harganya berlaku mulai hari ini.');
    }

    public function simpanKategori(Request $request, string $organisasi): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);
        $data = $request->validate(['nama' => ['required', 'string', 'max:100']]);

        try {
            $this->katalog->tambahKategori($k->koneksi, $k->koperasiId, trim($data['nama']));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['kategori' => $e->getMessage()])->withInput();
        }

        return redirect()->route('produk.daftar', $organisasi)->with('sukses', 'Kategori berhasil ditambahkan.');
    }

    public function tampil(Request $request, string $organisasi, string $produk): View
    {
        $k = $this->konteksInduk($request, $organisasi);
        $db = DB::connection($k->koneksi);
        $data = $this->produkDiKoperasi($k, $produk);

        return view('produk.tampil', [
            'organisasi' => $k->organisasi,
            'produk' => $data,
            'hariIni' => now()->toDateString(),
            'riwayatHarga' => $db->table('product_prices')->where('product_id', $produk)->orderByDesc('effective_from')->orderByDesc('id')->get(['id', 'price', 'effective_from', 'created_at']),
            'barcode' => $db->table('product_barcodes')->where('product_id', $produk)->orderBy('barcode')->pluck('barcode'),
        ]);
    }

    public function harga(Request $request, string $organisasi, string $produk): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);
        $this->produkDiKoperasi($k, $produk);

        $data = $request->validate([
            'harga' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'berlaku_dari' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->toDateString()],
        ], [
            'berlaku_dari.after_or_equal' => 'Harga baru hanya bisa berlaku mulai hari ini atau sesudahnya.',
        ]);

        $lama = DB::connection($k->koneksi)->table('product_prices')
            ->where('product_id', $produk)
            ->whereDate('effective_from', $data['berlaku_dari'])
            ->value('price');

        try {
            $this->katalog->tetapkanHarga($k->koneksi, $k->koperasiId, $produk, (float) $data['harga'], $data['berlaku_dari']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['harga' => $e->getMessage()])->withInput();
        }

        app(AuditService::class)->catat($request->user()->id, $lama === null ? 'tetapkan_harga' : 'koreksi_harga', 'produk', $produk, [
            'berlaku_dari' => $data['berlaku_dari'],
            'harga_lama' => $lama === null ? null : (float) $lama,
            'harga_baru' => (float) $data['harga'],
        ]);

        return redirect()->route('produk.tampil', [$organisasi, $produk])->with('sukses', 'Harga baru berhasil ditetapkan. Unit menerimanya setelah memperbarui data dari pusat.');
    }

    public function barcode(Request $request, string $organisasi, string $produk): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);
        $this->produkDiKoperasi($k, $produk);
        $data = $request->validate(['barcode' => ['required', 'string', 'max:50']]);

        try {
            $this->katalog->tambahBarcode($k->koneksi, $k->koperasiId, $produk, trim($data['barcode']));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['barcode' => $e->getMessage()])->withInput();
        }

        return redirect()->route('produk.tampil', [$organisasi, $produk])->with('sukses', 'Barcode berhasil ditambahkan.');
    }

    private function konteksInduk(Request $request, string $organisasi): object
    {
        $k = $this->konteks->untuk($organisasi, 'kopdes_induk');

        abort_unless($this->access->can($request->user(), 'produk.kelola', 'organization', $organisasi), 403, 'Akun ini tidak memiliki izin mengelola produk koperasi ini.');

        return $k;
    }

    private function produkDiKoperasi(object $k, string $produk): object
    {
        $data = DB::connection($k->koneksi)->table('products as p')
            ->leftJoin('product_categories as c', 'c.id', '=', 'p.product_category_id')
            ->leftJoin('product_units as s', function ($j) {
                $j->on('s.product_id', '=', 'p.id')->where('s.is_base', true);
            })
            ->where('p.id', $produk)
            ->where('p.cooperative_id', $k->koperasiId)
            ->first(['p.id', 'p.code', 'p.name', 'p.status', 'c.name as kategori', 's.name as satuan']);

        abort_if($data === null, 404);

        return $data;
    }
}
