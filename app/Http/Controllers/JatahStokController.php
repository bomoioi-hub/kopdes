<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\KonteksKoperasiService;
use App\Services\StockAllocationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar jatah stok unit.
 *
 * Koperasi induk menetapkan batas jatah setiap unit per produk (batas.tetapkan) dan memutuskan pengajuan kenaikan
 * (stok.setujui_kenaikan_jatah). Unit melihat jatahnya dan mengajukan kenaikan sampai batas (stok.ajukan_kenaikan_jatah).
 * Jatah berjalan adalah jumlah yang boleh dijual unit saat offline. Semua aturan dijalankan StockAllocationService.
 */
class JatahStokController extends Controller
{
    use MemilihOrganisasi;

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private StockAllocationService $jatah,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['batas.tetapkan', 'stok.setujui_kenaikan_jatah', 'stok.ajukan_kenaikan_jatah'], 'Jatah Stok', 'jatah.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        [$k, $peran] = $this->konteksJatah($request, $organisasi);
        $db = DB::connection($k->koneksi);

        $produk = $db->table('products')->where('cooperative_id', $k->koperasiId)->where('status', 'aktif')->orderBy('code')->get(['id', 'code', 'name']);

        if ($peran === 'unit') {
            return view('jatah.unit', [
                'organisasi' => $k->organisasi,
                'produk' => $produk,
                'alokasi' => $db->table('stock_allocations')->where('cooperative_unit_id', $k->unitId)->get()->keyBy('product_id'),
                'pengajuan' => $this->lengkapi($k, $this->pengajuan($k)->get())->where('unit_id', $k->unitId)->take(30)->values(),
            ]);
        }

        $unit = $db->table('cooperative_units')->where('cooperative_id', $k->koperasiId)->orderBy('name')->get(['id', 'name']);
        $unitDipilih = $unit->firstWhere('id', $request->query('unit')) ?? $unit->first();

        return view('jatah.induk', [
            'organisasi' => $k->organisasi,
            'produk' => $produk,
            'unit' => $unit,
            'unitDipilih' => $unitDipilih,
            'alokasi' => $unitDipilih === null ? collect() : $db->table('stock_allocations')->where('cooperative_unit_id', $unitDipilih->id)->get()->keyBy('product_id'),
            'menunggu' => $this->lengkapi($k, $this->pengajuan($k)->where('ar.status', 'pending')->get()),
            'riwayat' => $this->lengkapi($k, $this->pengajuan($k)->where('ar.status', '!=', 'pending')->limit(20)->get()),
        ]);
    }

    public function batas(Request $request, string $organisasi): RedirectResponse
    {
        [$k, $peran] = $this->konteksJatah($request, $organisasi);
        abort_unless($peran === 'induk', 403);

        $data = $request->validate([
            'unit_id' => ['required', 'uuid'],
            'product_id' => ['required', 'uuid'],
            'batas' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ]);

        try {
            $this->jatah->tetapkanBatas($request->user(), $k->koneksi, $k->koperasiId, $data['unit_id'], $data['product_id'], (float) $data['batas']);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['jatah' => $e->getMessage()]);
        }

        return redirect()->route('jatah.daftar', [$organisasi, 'unit' => $data['unit_id']])->with('sukses', 'Batas jatah berhasil ditetapkan.');
    }

    public function ajukan(Request $request, string $organisasi): RedirectResponse
    {
        [$k, $peran] = $this->konteksJatah($request, $organisasi);
        abort_unless($peran === 'unit', 403);

        $data = $request->validate([
            'product_id' => ['required', 'uuid'],
            'tambahan' => ['required', 'numeric', 'gt:0', 'max:100000000'],
        ]);

        try {
            $this->jatah->ajukanKenaikan($request->user(), $k->koneksi, $k->koperasiId, $k->unitId, $data['product_id'], (float) $data['tambahan']);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['jatah' => $e->getMessage()]);
        }

        return redirect()->route('jatah.daftar', $organisasi)->with('sukses', 'Pengajuan kenaikan jatah dikirim dan menunggu keputusan koperasi induk.');
    }

    public function putuskan(Request $request, string $organisasi, string $pengajuan): RedirectResponse
    {
        [$k, $peran] = $this->konteksJatah($request, $organisasi);
        abort_unless($peran === 'induk', 403);

        // Pengajuan harus milik koperasi ini, supaya id pengajuan koperasi lain tidak bisa diputuskan dari sini.
        abort_if($this->pengajuan($k)->where('ar.id', $pengajuan)->doesntExist(), 404);

        $data = $request->validate(['keputusan' => ['required', 'in:setuju,tolak']]);

        try {
            $this->jatah->putuskan($request->user(), $k->koneksi, $pengajuan, $data['keputusan'] === 'setuju');
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['jatah' => $e->getMessage()]);
        }

        return redirect()->route('jatah.daftar', $organisasi)->with('sukses', $data['keputusan'] === 'setuju' ? 'Pengajuan disetujui dan jatah unit bertambah.' : 'Pengajuan ditolak.');
    }

    /**
     * @return array{0: object, 1: 'induk'|'unit'}
     */
    private function konteksJatah(Request $request, string $organisasi): array
    {
        $tipe = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('type');
        abort_unless(in_array($tipe, ['kopdes_induk', 'kopdes_unit'], true), 404);

        $k = $this->konteks->untuk($organisasi, $tipe);
        $pengguna = $request->user();

        $boleh = $tipe === 'kopdes_induk'
            ? $this->access->can($pengguna, 'batas.tetapkan', 'organization', $organisasi) || $this->access->can($pengguna, 'stok.setujui_kenaikan_jatah', 'organization', $organisasi)
            : $this->access->can($pengguna, 'stok.ajukan_kenaikan_jatah', 'organization', $organisasi);

        abort_unless($boleh, 403, 'Akun ini tidak memiliki izin jatah stok di organisasi ini.');

        return [$k, $tipe === 'kopdes_induk' ? 'induk' : 'unit'];
    }

    /**
     * Mengurai muatan pengajuan dan menambahkan nama unit, barang, dan pengaju untuk ditampilkan.
     */
    private function lengkapi(object $k, $daftar)
    {
        $db = DB::connection($k->koneksi);
        $unit = $db->table('cooperative_units')->where('cooperative_id', $k->koperasiId)->pluck('name', 'id');
        $produk = $db->table('products')->where('cooperative_id', $k->koperasiId)->pluck('name', 'id');
        $pengaju = DB::connection('kopdes_national')->table('users')->whereIn('id', $daftar->pluck('requested_by')->unique())->pluck('name', 'id');

        return $daftar->map(function ($p) use ($unit, $produk, $pengaju) {
            $muatan = json_decode((string) $p->payload, true) ?: [];

            return (object) [
                'id' => $p->id,
                'status' => $p->status,
                'unit_id' => $muatan['cooperative_unit_id'] ?? null,
                'unit' => $unit[$muatan['cooperative_unit_id'] ?? ''] ?? '-',
                'produk' => $produk[$muatan['product_id'] ?? ''] ?? '-',
                'tambahan' => (float) ($muatan['tambahan'] ?? 0),
                'pengaju' => $pengaju[$p->requested_by] ?? '-',
                'diajukan' => $p->created_at,
                'diputuskan' => $p->decided_at,
            ];
        });
    }

    private function pengajuan(object $k)
    {
        $db = DB::connection($k->koneksi);

        return $db->table('approval_requests as ar')
            ->where('ar.cooperative_id', $k->koperasiId)
            ->where('ar.type', 'kenaikan_jatah')
            ->orderByDesc('ar.created_at')
            ->select('ar.id', 'ar.payload', 'ar.status', 'ar.requested_by', 'ar.created_at', 'ar.decided_at');
    }
}
