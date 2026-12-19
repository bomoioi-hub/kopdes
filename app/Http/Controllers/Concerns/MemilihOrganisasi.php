<?php

namespace App\Http\Controllers\Concerns;

use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Halaman awal menu yang bekerja per organisasi. Jika pengguna hanya memegang satu organisasi,
 * ia langsung diarahkan ke organisasi itu. Jika lebih dari satu, ia diminta memilih.
 */
trait MemilihOrganisasi
{
    /**
     * @param  array<int, string>  $izin
     */
    protected function pilihOrganisasi(Request $request, array $izin, string $judul, string $rute): View|RedirectResponse
    {
        $id = app(MenuService::class)->organisasiDenganIzin($request->user(), $izin);

        if (count($id) === 1) {
            return redirect()->route($rute, $id[0]);
        }

        $organisasi = DB::connection('kopdes_national')->table('organizations')
            ->whereIn('id', $id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('organisasi.pilih', ['judul' => $judul, 'rute' => $rute, 'organisasi' => $organisasi]);
    }
}
