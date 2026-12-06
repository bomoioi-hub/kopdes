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
use Symfony\Component\HttpFoundation\StreamedResponse;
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

    public function nasionalCsv(Request $request): StreamedResponse
    {
        $data = $this->analitik->nasional($request->user());

        $baris = [['provinsi', 'status', 'koperasi', 'unit', 'anggota_aktif', 'penjualan_bersih', 'simpanan']];

        foreach ($data['per_provinsi'] as $p) {
            $baris[] = [
                $p['provinsi'],
                $p['status'],
                $p['koperasi'] ?? '',
                $p['unit'] ?? '',
                $p['anggota_aktif'] ?? '',
                $p['penjualan_bersih'] ?? '',
                $p['simpanan'] ?? '',
            ];
        }

        return $this->unduhCsv($baris, 'laporan-nasional-'.now()->format('Ymd').'.csv');
    }

    public function regionalCsv(Request $request, string $provinsi): StreamedResponse
    {
        $data = $this->analitik->regional($request->user(), $provinsi);

        $baris = [['koperasi', 'unit', 'anggota_aktif', 'penjualan_bersih', 'simpanan']];

        foreach ($data['koperasi'] as $k) {
            $baris[] = [$k['nama'], $k['unit'], $k['anggota_aktif'], $k['penjualan_bersih'], $k['simpanan']];
        }

        return $this->unduhCsv($baris, 'laporan-regional-'.$provinsi.'-'.now()->format('Ymd').'.csv');
    }

    public function peta(Request $request, string $provinsi): View
    {
        $data = $this->analitik->peta($request->user(), $provinsi);

        $nama = DB::connection('kopdes_national')->table('provinces')->where('code', $provinsi)->value('name');

        return view('laporan.peta', ['data' => $data, 'namaProvinsi' => $nama]);
    }

    /**
     * @param  array<int, array<int, mixed>>  $baris
     */
    private function unduhCsv(array $baris, string $namaBerkas): StreamedResponse
    {
        return response()->streamDownload(function () use ($baris) {
            $keluaran = fopen('php://output', 'w');

            foreach ($baris as $isi) {
                fputcsv($keluaran, array_map([$this, 'amankanSel'], $isi));
            }

            fclose($keluaran);
        }, $namaBerkas, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Sel teks yang diawali karakter rumus diberi apostrof, agar tidak dijalankan sebagai rumus saat dibuka
     * di spreadsheet. Angka dibiarkan apa adanya.
     */
    private function amankanSel(mixed $nilai): mixed
    {
        if (is_string($nilai) && $nilai !== '' && in_array($nilai[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$nilai;
        }

        return $nilai;
    }
}
