<?php

namespace App\Http\Controllers;

use App\Services\AccessChecker;
use App\Services\KunciManajerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $manajer = DB::connection('kopdes_national')->table('manager_public_keys as k')
            ->join('users as u', 'u.id', '=', 'k.user_id')
            ->join('user_roles as r', function ($join) use ($organisasi) {
                $join->on('r.user_id', '=', 'k.user_id')
                    ->where('r.scope_type', '=', 'organization')
                    ->where('r.scope_code', '=', $organisasi);
            })
            ->whereNull('k.revoked_at')
            ->orderBy('u.name')
            ->get(['u.id', 'u.name', 'k.created_at']);

        return view('kunci.daftar', [
            'organisasi' => $organisasi,
            'manajer' => $manajer,
        ]);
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
