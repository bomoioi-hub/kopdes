<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MemilihOrganisasi;
use App\Services\AccessChecker;
use App\Services\KonteksKoperasiService;
use App\Services\LaporanKeuanganService;
use App\Services\TutupBukuService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Layar tutup buku tahunan dan pembagian SHU untuk koperasi induk (izin keuangan.tutup_buku).
 *
 * Dari layar ini hanya tahun yang sudah berakhir yang bisa ditutup. Tutup buku tidak bisa dibatalkan,
 * sehingga pengguna harus mencentang konfirmasi. Perhitungan dan pembagian SHU dijalankan TutupBukuService.
 */
class TutupBukuController extends Controller
{
    use MemilihOrganisasi;

    public const KATEGORI = [
        'jasa_anggota' => 'Jasa anggota',
        'pengurus_pengawas' => 'Pengurus dan pengawas',
        'pendidikan' => 'Dana pendidikan',
        'sosial' => 'Dana sosial',
        'pengembangan' => 'Dana pengembangan',
        'cadangan' => 'Cadangan',
    ];

    public function __construct(
        private KonteksKoperasiService $konteks,
        private AccessChecker $access,
        private TutupBukuService $tutupBuku,
        private LaporanKeuanganService $laporan,
    ) {
    }

    public function pilih(Request $request): View|RedirectResponse
    {
        return $this->pilihOrganisasi($request, ['keuangan.tutup_buku'], 'Tutup Buku & SHU', 'tutup-buku.daftar');
    }

    public function index(Request $request, string $organisasi): View
    {
        $k = $this->konteksInduk($request, $organisasi);
        $db = DB::connection($k->koneksi);

        $periode = $db->table('fiscal_periods')
            ->where('cooperative_id', $k->koperasiId)
            ->orderByDesc('year')
            ->get(['year', 'laba_bersih', 'shu_dibagi', 'closed_by', 'closed_at']);

        $penutup = DB::connection('kopdes_national')->table('users')
            ->whereIn('id', $periode->pluck('closed_by')->unique())
            ->pluck('name', 'id');

        $kandidat = [];
        foreach ($this->tahunBisaDitutup($k, $periode->pluck('year')->map(fn ($t) => (int) $t)->all()) as $tahun) {
            $kandidat[$tahun] = $this->laporan->labaRugi($request->user(), $k->koneksi, $k->koperasiId, "{$tahun}-01-01", "{$tahun}-12-31")['laba_bersih'];
        }

        $persen = config('kopdes.shu.persen');

        return view('tutup-buku.daftar', [
            'organisasi' => $k->organisasi,
            'periode' => $periode,
            'penutup' => $penutup,
            'kandidat' => $kandidat,
            'tahunBerjalan' => (int) now()->year,
            'persen' => $persen + ['cadangan' => max(0, 100 - array_sum($persen))],
            'kategori' => self::KATEGORI,
        ]);
    }

    public function tutup(Request $request, string $organisasi): RedirectResponse
    {
        $k = $this->konteksInduk($request, $organisasi);

        $data = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000'],
            'konfirmasi' => ['accepted'],
        ], [
            'konfirmasi.accepted' => 'Centang konfirmasi bahwa tutup buku tidak dapat dibatalkan.',
        ]);

        $tahun = (int) $data['tahun'];

        if ($tahun >= (int) now()->year) {
            return back()->withErrors(['tutup' => "Tahun {$tahun} belum berakhir dan belum bisa ditutup dari layar ini."]);
        }

        try {
            $this->tutupBuku->tutup($request->user(), $k->koneksi, $k->koperasiId, $tahun);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['tutup' => $e->getMessage()]);
        }

        return redirect()->route('tutup-buku.tampil', [$organisasi, $tahun])->with('sukses', "Buku tahun {$tahun} berhasil ditutup.");
    }

    public function tampil(Request $request, string $organisasi, int $tahun): View
    {
        $k = $this->konteksInduk($request, $organisasi);
        $db = DB::connection($k->koneksi);

        $periode = $db->table('fiscal_periods')
            ->where('cooperative_id', $k->koperasiId)
            ->where('year', $tahun)
            ->first();

        abort_if($periode === null, 404);

        return view('tutup-buku.tampil', [
            'organisasi' => $k->organisasi,
            'periode' => $periode,
            'penutup' => DB::connection('kopdes_national')->table('users')->where('id', $periode->closed_by)->value('name'),
            'kategori' => self::KATEGORI,
            'alokasi' => $db->table('shu_allocations')->where('fiscal_period_id', $periode->id)->orderBy('id')->get(['kategori', 'jumlah']),
            'anggota' => $db->table('member_shu as ms')
                ->join('members as m', 'm.id', '=', 'ms.member_id')
                ->join('cooperative_units as u', 'u.id', '=', 'm.cooperative_unit_id')
                ->where('ms.fiscal_period_id', $periode->id)
                ->orderBy('m.member_number')
                ->get(['m.member_number', 'm.name', 'u.name as unit', 'ms.jumlah']),
        ]);
    }

    private function konteksInduk(Request $request, string $organisasi): object
    {
        $k = $this->konteks->untuk($organisasi, 'kopdes_induk');

        abort_unless($this->access->can($request->user(), 'keuangan.tutup_buku', 'organization', $organisasi), 403, 'Akun ini tidak memiliki izin menutup buku koperasi ini.');

        return $k;
    }

    /**
     * Tahun yang sudah berakhir, belum ditutup, dan memiliki jurnal. Dimulai dari tahun jurnal pertama koperasi.
     *
     * @param  array<int, int>  $sudahDitutup
     * @return array<int, int>
     */
    private function tahunBisaDitutup(object $k, array $sudahDitutup): array
    {
        $pertama = DB::connection($k->koneksi)->table('journal_entries')
            ->where('cooperative_id', $k->koperasiId)
            ->min('entry_date');

        if ($pertama === null) {
            return [];
        }

        $tahun = [];
        for ($t = (int) substr((string) $pertama, 0, 4); $t < (int) now()->year; $t++) {
            if (! in_array($t, $sudahDitutup, true)) {
                $tahun[] = $t;
            }
        }

        return $tahun;
    }
}
