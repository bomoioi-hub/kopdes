<?php

namespace App\Http\Controllers;

use App\Services\AccessChecker;
use App\Services\LocalPosService;
use App\Services\LocalSnapshotService;
use App\Services\LocalSyncService;
use App\Services\RegionalDatabaseManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

/**
 * Layar kasir di komputer unit. Berjalan di database lokal, sehingga tetap bisa dipakai saat offline.
 *
 * Kasir hanya bisa memakai layar ini jika akunnya memiliki izin penjualan.buat pada organisasi unit.
 * Penyegaran data memerlukan koneksi ke database regional dan hanya dilakukan saat online.
 */
class KasirLokalController extends Controller
{
    public function __construct(
        private LocalPosService $pos,
        private LocalSnapshotService $snapshot,
        private LocalSyncService $sinkron,
        private RegionalDatabaseManager $regional,
        private AccessChecker $access,
    ) {
    }

    public function index(Request $request): View
    {
        $organisasi = $this->organisasiUnit($request);
        $bisaDiskon = $this->access->can($request->user(), 'penjualan.diskon', 'organization', $organisasi);

        $produk = DB::connection('kopdes_local')->table('local_products')
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'unit_price' => (float) $p->unit_price,
                'sisa' => $this->pos->sisaJatah($p->id),
            ]);

        return view('lokal.kasir', [
            'produk' => $produk,
            'kunci' => (string) Str::uuid(),
            'organisasi' => $organisasi,
            'bisaDiskon' => $bisaDiskon,
            'tertunda' => DB::connection('kopdes_local')->table('local_sales')->whereNull('synced_at')->count(),
            'galat' => DB::connection('kopdes_local')->table('local_sales')->whereNull('synced_at')->whereNotNull('sync_error')->orderByDesc('created_at')->value('sync_error'),
        ]);
    }

    public function jual(Request $request): RedirectResponse
    {
        $organisasi = $this->organisasiUnit($request);

        $data = $request->validate([
            'jumlah' => ['array'],
            'jumlah.*' => ['nullable', 'numeric', 'min:0'],
            'metode' => ['nullable', 'in:tunai,transfer,qris'],
            'penyedia' => ['nullable', 'string', 'max:100'],
            'tunai' => ['nullable', 'numeric', 'min:0'],
            'diskon' => ['nullable', 'numeric', 'min:0'],
            'alasan_diskon' => ['nullable', 'string', 'max:255'],
            'kunci' => ['required', 'string', 'max:64'],
        ]);

        $barang = [];

        foreach ($data['jumlah'] ?? [] as $productId => $jumlah) {
            if ((float) $jumlah > 0) {
                $barang[] = ['product_id' => (string) $productId, 'quantity' => (float) $jumlah];
            }
        }

        try {
            $id = $this->pos->jual(
                $request->user()->id,
                $data['kunci'],
                $barang,
                (float) ($data['tunai'] ?? 0),
                (float) ($data['diskon'] ?? 0),
                $data['alasan_diskon'] ?? null,
                $organisasi,
                $data['metode'] ?? 'tunai',
                $data['penyedia'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['jual' => $e->getMessage()]);
        }

        return redirect()->route('lokal.kasir')->with('sukses', "Penjualan tercatat dengan nomor {$id}.");
    }

    public function segarkan(Request $request): RedirectResponse
    {
        $organisasi = $this->organisasiUnit($request);

        $provinsi = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('province_code');

        try {
            $koneksi = $this->regional->connectionFor($provinsi);
        } catch (Throwable $e) {
            Log::warning('Penyegaran kasir lokal: database regional tidak dapat dihubungi.', ['error' => $e->getMessage()]);

            return back()->withErrors(['segarkan' => 'Database regional tidak dapat dihubungi. Data lokal belum diperbarui.']);
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->first(['id', 'cooperative_id']);

        if ($unit === null) {
            return back()->withErrors(['segarkan' => 'Unit ini belum terdaftar di database regional.']);
        }

        $hasil = $this->snapshot->segarkan($koneksi, $unit->cooperative_id, $unit->id);

        return redirect()->route('lokal.kasir')
            ->with('sukses', "Data diperbarui: {$hasil['produk']} produk dan {$hasil['jatah']} jatah.");
    }

    public function sinkron(Request $request): RedirectResponse
    {
        $organisasi = $this->organisasiUnit($request);

        $provinsi = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('province_code');

        try {
            $koneksi = $this->regional->connectionFor($provinsi);
        } catch (Throwable $e) {
            Log::warning('Sinkron penjualan: database regional tidak dapat dihubungi.', ['error' => $e->getMessage()]);

            return back()->withErrors(['sinkron' => 'Database regional tidak dapat dihubungi. Penjualan tetap tertunda.']);
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->first(['id', 'cooperative_id']);
        $gudang = $unit === null ? null : DB::connection($koneksi)->table('warehouses')->where('cooperative_unit_id', $unit->id)->value('id');

        if ($unit === null || $gudang === null) {
            return back()->withErrors(['sinkron' => 'Unit atau gudang unit belum terdaftar di database regional.']);
        }

        $hasil = $this->sinkron->kirimTertunda($koneksi, $unit->cooperative_id, $unit->id, $gudang);

        return redirect()->route('lokal.kasir')
            ->with('sukses', "Sinkronisasi selesai: {$hasil['terkirim']} terkirim, {$hasil['tertunda']} masih tertunda.");
    }

    /**
     * Organisasi unit tempat akun ini berwenang menjual. Menghentikan permintaan jika tidak ada.
     */
    private function organisasiUnit(Request $request): string
    {
        $pengguna = $request->user();

        $organisasi = DB::connection('kopdes_national')->table('user_roles as ur')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $pengguna->id)
            ->where('ur.scope_type', 'organization')
            ->where('p.name', 'penjualan.buat')
            ->orderBy('ur.scope_code')
            ->value('ur.scope_code');

        if ($organisasi === null || ! $this->access->can($pengguna, 'penjualan.buat', 'organization', $organisasi)) {
            abort(403, 'Akun ini tidak memiliki izin melakukan penjualan di unit.');
        }

        return $organisasi;
    }
}
