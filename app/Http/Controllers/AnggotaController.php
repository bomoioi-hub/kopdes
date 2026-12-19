<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\AnggotaService;
use App\Services\KonteksKoperasiService;
use App\Services\SimpananService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar keanggotaan dan simpanan di unit desa/kelurahan.
 *
 * Hanya akun dengan izin anggota.kelola di unit tersebut yang bisa membuka layar ini. Pendaftaran, penonaktifan,
 * dan pencatatan simpanan dijalankan oleh AnggotaService dan SimpananService, yang juga memeriksa izin
 * (anggota.kelola) sehingga aturan yang sama berlaku untuk layar web dan jalur lain.
 */
class AnggotaController extends Controller
{
    use MemilihOrganisasi;

    private const JENIS = [
        'simpanan_pokok' => 'Simpanan pokok',
        'simpanan_wajib' => 'Simpanan wajib',
        'simpanan_sukarela' => 'Simpanan sukarela',
    ];

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private AnggotaService $anggota,
        private SimpananService $simpanan,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['anggota.kelola'], 'Anggota & Simpanan', 'anggota.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        $k = $this->konteksUnit($request, $organisasi);
        $db = DB::connection($k->koneksi);

        $anggota = $db->table('members as m')
            ->leftJoin('savings_transactions as s', 's.member_id', '=', 'm.id')
            ->where('m.cooperative_unit_id', $k->unitId)
            ->groupBy('m.id', 'm.member_number', 'm.name', 'm.phone', 'm.status', 'm.joined_at')
            ->orderBy('m.member_number')
            ->select(
                'm.id', 'm.member_number', 'm.name', 'm.phone', 'm.status', 'm.joined_at',
                DB::raw("COALESCE(SUM(CASE WHEN s.jenis = 'simpanan_pokok' THEN s.amount END), 0) as pokok"),
                DB::raw("COALESCE(SUM(CASE WHEN s.jenis = 'simpanan_wajib' THEN s.amount END), 0) as wajib"),
                DB::raw("COALESCE(SUM(CASE WHEN s.jenis = 'simpanan_sukarela' THEN s.amount END), 0) as sukarela"),
            )
            ->get();

        return view('anggota.daftar', [
            'organisasi' => $k->organisasi,
            'anggota' => $anggota,
            'aktif' => $anggota->where('status', 'aktif')->count(),
            'totalSimpanan' => $anggota->sum(fn ($a) => (float) $a->pokok + (float) $a->wajib + (float) $a->sukarela),
        ]);
    }

    public function simpan(Request $request, string $organisasi): RedirectResponse
    {
        $k = $this->konteksUnit($request, $organisasi);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'telepon' => ['nullable', 'string', 'max:30'],
            'alamat' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $id = $this->anggota->daftarkan($request->user(), $k->koneksi, $k->koperasiId, $k->unitId, $data['nama'], $data['telepon'] ?? null, $data['alamat'] ?? null);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['anggota' => $e->getMessage()])->withInput();
        }

        return redirect()->route('anggota.tampil', [$organisasi, $id])->with('sukses', 'Anggota baru berhasil didaftarkan.');
    }

    public function tampil(Request $request, string $organisasi, string $anggota): View
    {
        $k = $this->konteksUnit($request, $organisasi);
        $data = $this->anggotaDiUnit($k, $anggota);
        $db = DB::connection($k->koneksi);

        $saldo = [];
        foreach (array_keys(self::JENIS) as $jenis) {
            $saldo[$jenis] = $this->simpanan->saldo($k->koneksi, $anggota, $jenis);
        }

        return view('anggota.tampil', [
            'organisasi' => $k->organisasi,
            'anggota' => $data,
            'saldo' => $saldo,
            'jenis' => self::JENIS,
            'riwayat' => $db->table('savings_transactions')
                ->where('member_id', $anggota)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(['jenis', 'amount', 'reference', 'created_at']),
        ]);
    }

    public function catatSimpanan(Request $request, string $organisasi, string $anggota): RedirectResponse
    {
        $k = $this->konteksUnit($request, $organisasi);
        $this->anggotaDiUnit($k, $anggota);

        $data = $request->validate([
            'jenis' => ['required', 'in:'.implode(',', array_keys(self::JENIS))],
            'arah' => ['required', 'in:setoran,penarikan'],
            'jumlah' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'referensi' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->simpanan->catat($request->user(), $k->koneksi, $k->koperasiId, $anggota, $data['jenis'], $data['arah'], (float) $data['jumlah'], $data['referensi'] ?? null);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['simpanan' => $e->getMessage()])->withInput();
        }

        $label = $data['arah'] === 'setoran' ? 'Setoran' : 'Penarikan';

        return redirect()->route('anggota.tampil', [$organisasi, $anggota])->with('sukses', "{$label} ".strtolower(self::JENIS[$data['jenis']]).' berhasil dicatat.');
    }

    public function nonaktifkan(Request $request, string $organisasi, string $anggota): RedirectResponse
    {
        $k = $this->konteksUnit($request, $organisasi);
        $this->anggotaDiUnit($k, $anggota);

        try {
            $this->anggota->nonaktifkan($request->user(), $k->koneksi, $k->koperasiId, $anggota);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['anggota' => $e->getMessage()]);
        }

        return redirect()->route('anggota.tampil', [$organisasi, $anggota])->with('sukses', 'Anggota dinonaktifkan. Data dan riwayat simpanannya tetap tersimpan.');
    }

    private function konteksUnit(Request $request, string $organisasi): object
    {
        $k = $this->konteks->untuk($organisasi, 'kopdes_unit');

        abort_unless($this->access->can($request->user(), 'anggota.kelola', 'organization', $organisasi), 403, 'Akun ini tidak memiliki izin mengelola anggota di unit ini.');

        return $k;
    }

    /**
     * Anggota harus terdaftar di unit pada alamat halaman, supaya id anggota unit lain tidak bisa dipakai di sini.
     */
    private function anggotaDiUnit(object $k, string $anggota): object
    {
        $data = DB::connection($k->koneksi)->table('members')
            ->where('id', $anggota)
            ->where('cooperative_unit_id', $k->unitId)
            ->first(['id', 'member_number', 'name', 'phone', 'address', 'status', 'joined_at']);

        abort_if($data === null, 404);

        return $data;
    }
}
