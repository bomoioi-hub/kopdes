<?php

namespace App\Http\Controllers;

use App\Services\AccessChecker;
use App\Services\AnalitikService;
use App\Services\LaporanKeuanganService;
use App\Services\MenuService;
use App\Services\RegionalDatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * Halaman laporan. Setiap metode memeriksa izinnya sendiri lewat layanan yang dipanggil,
 * sehingga menu yang tersembunyi tidak bisa dipakai untuk membuka laporan.
 */
class LaporanController extends Controller
{
    public function __construct(
        private AnalitikService $analitik,
        private LaporanKeuanganService $keuangan,
        private RegionalDatabaseManager $regional,
        private AccessChecker $access,
        private MenuService $menu,
    ) {
    }

    public function nasional(Request $request): View
    {
        $data = $this->analitik->nasional($request->user());

        return view('laporan.nasional', ['data' => $data]);
    }

    public function regionalDaftar(Request $request): View
    {
        $provinsi = DB::connection('kopdes_national')
            ->table('provinces')
            ->whereIn('code', $this->menu->provinsiRegional($request->user()))
            ->orderBy('name')
            ->get(['code', 'name']);

        return view('laporan.regional-daftar', ['provinsi' => $provinsi]);
    }

    public function regional(Request $request, string $provinsi): View
    {
        $data = $this->analitik->regional($request->user(), $provinsi);

        $nama = DB::connection('kopdes_national')->table('provinces')->where('code', $provinsi)->value('name');

        return view('laporan.regional', ['data' => $data, 'namaProvinsi' => $nama]);
    }

    public function keuanganDaftar(Request $request): View
    {
        $organisasi = DB::connection('kopdes_national')
            ->table('organizations')
            ->whereIn('id', $this->menu->organisasiKeuangan($request->user()))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('laporan.keuangan-daftar', ['organisasi' => $organisasi]);
    }

    public function keuangan(Request $request, string $organisasi): View
    {
        $pengguna = $request->user();

        if (! $this->access->can($pengguna, 'keuangan.lihat', 'organization', $organisasi)) {
            abort(403, 'Akun ini tidak memiliki izin melihat laporan keuangan koperasi ini.');
        }

        $induk = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->first();

        if ($induk === null) {
            abort(404);
        }

        try {
            $koneksi = $this->regional->connectionFor($induk->province_code);
        } catch (Throwable $e) {
            Log::warning('Laporan keuangan: database regional tidak dapat dibaca.', ['error' => $e->getMessage()]);
            abort(503, 'Database regional provinsi ini sedang tidak dapat dihubungi.');
        }

        $koperasi = DB::connection($koneksi)->table('cooperatives')->where('organization_id', $organisasi)->value('id');

        if ($koperasi === null) {
            abort(404, 'Data koperasi untuk organisasi ini belum terdaftar di database regional.');
        }

        $sampai = now()->toDateString();
        $dari = now()->startOfYear()->toDateString();

        return view('laporan.keuangan', [
            'namaKoperasi' => $induk->name,
            'dari' => $dari,
            'sampai' => $sampai,
            'neraca' => $this->keuangan->neraca($pengguna, $koneksi, $koperasi, $sampai),
            'labaRugi' => $this->keuangan->labaRugi($pengguna, $koneksi, $koperasi, $dari, $sampai),
        ]);
    }
}
