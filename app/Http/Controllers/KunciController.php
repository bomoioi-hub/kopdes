<?php

namespace App\Http\Controllers;

use App\Services\AccessChecker;
use App\Services\KunciManajerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar pencabutan kunci manajer. Hanya mengubah kunci publik di database nasional. Kunci privat tidak pernah
 * melewati layar ini, sehingga penerbitan dan penggantian kunci tetap dilakukan lewat perangkat fisik.
 *
 * Akun hanya bisa mencabut kunci pada organisasi yang memiliki izin peran.tetapkan. Pemeriksaan izin ada di
 * KunciManajerService dan menghasilkan 403 jika tidak memenuhi syarat.
 */
class KunciController extends Controller
{
    public function __construct(private KunciManajerService $kunci, private AccessChecker $access)
    {
    }

    public function index(Request $request, string $organisasi): View
    {
        abort_unless($this->access->can($request->user(), 'peran.tetapkan', 'organization', $organisasi), 403);

        return view('kunci.daftar', [
            'organisasi' => $organisasi,
            'manajer' => $this->kunci->daftarKunciAktif($organisasi),
            'bukti' => $this->kunci->daftarBukti($organisasi),
            'masaBerlaku' => (int) config('kopdes.kunci.masa_berlaku_hari', 365),
            'peringatan' => (int) config('kopdes.kunci.peringatan_hari', 30),
        ]);
    }

    public function simpanBukti(Request $request, string $organisasi): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'jenis' => ['required', 'in:terbit,kembali'],
            'nomor_berita' => ['required', 'string', 'max:100'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->kunci->catatPenyerahan(
                $request->user(),
                (int) $data['user_id'],
                $organisasi,
                $data['jenis'],
                $data['nomor_berita'],
                $data['tanggal'],
                $data['catatan'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['bukti' => $e->getMessage()])->withInput();
        }

        return redirect()->route('kunci.daftar', $organisasi)->with('sukses', 'Bukti penyerahan kunci berhasil dicatat.');
    }

    public function cabut(Request $request, string $organisasi): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);

        try {
            $this->kunci->cabut($request->user(), (int) $data['user_id'], $organisasi);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['cabut' => $e->getMessage()]);
        }

        return redirect()->route('kunci.daftar', $organisasi)->with('sukses', 'Kunci manajer berhasil dicabut.');
    }
}
