<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AnggotaService;
use App\Services\DistribusiService;
use App\Services\LaporanKeuanganService;
use App\Services\TutupBukuService;
use App\Services\PengadaanService;
use App\Services\PosSaleService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\SimpananService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji tutup buku, jurnal penutup, dan pembagian SHU.
 */
class TutupBukuTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudangInduk;

    private string $gudangUnit;

    private string $produk;

    private string $pemasok;

    private User $induk;

    private User $kasir;

    private User $indukLain;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 09:00:00');

        $this->siapkanDatabaseNasional();
        (new AccessSeeder)->run();
        $this->koneksi = $this->siapkanDataWilayahDanRegional();

        $koperasi = app(RegionalCooperativeService::class);
        $this->koperasi = $koperasi->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $this->unit = $koperasi->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');

        $katalog = app(ProductCatalogService::class);
        $this->gudangInduk = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Induk');
        $this->gudangUnit = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');
        $this->pemasok = $katalog->tambahPemasok($this->koneksi, $this->koperasi, 'Pemasok Uji');

        $idInduk = $this->akunUji('Induk Uji');
        $this->beriPeranUji($idInduk, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($idInduk);

        $idKasir = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($idKasir, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($idKasir);

        $idLain = $this->akunUji('Induk Lain Uji');
        $this->beriPeranUji($idLain, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $this->indukLain = User::on('kopdes_national')->find($idLain);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Membeli 10 kg seharga 8.000 per kg, lalu mengirimkannya ke gudang unit.
     */
    private function stokKeUnit(): void
    {
        $pengadaan = app(PengadaanService::class);
        $pesanan = $pengadaan->buatPesanan($this->induk, $this->koneksi, $this->koperasi, $this->pemasok, [
            ['product_id' => $this->produk, 'quantity' => 10, 'unit_cost' => 8000],
        ]);
        $itemId = (int) DB::connection($this->koneksi)->table('purchase_order_items')->where('purchase_order_id', $pesanan)->value('id');

        $pengadaan->terimaBarang($this->induk, $this->koneksi, $this->koperasi, $pesanan, $this->gudangInduk, [
            ['item_id' => $itemId, 'quantity' => 10, 'kode_batch' => 'B-1', 'kedaluwarsa' => null],
        ]);

        $suratJalan = app(DistribusiService::class)->buatDanKirim($this->induk, $this->koneksi, $this->koperasi, $this->gudangInduk, $this->gudangUnit, [
            ['product_id' => $this->produk, 'quantity' => 10],
        ]);
        app(DistribusiService::class)->terimaSuratJalan($this->kasir, $this->koneksi, $this->koperasi, $suratJalan);
    }

    private function jual(float $jumlah): string
    {
        return app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudangUnit, $this->kasir,
            'KUNCI-'.uniqid(),
            [['product_id' => $this->produk, 'quantity' => $jumlah]],
            [['method' => 'tunai', 'amount' => 10000 * $jumlah]]
        );
    }

    private function neraca(?User $siapa = null): array
    {
        return app(LaporanKeuanganService::class)->neraca($siapa ?? $this->induk, $this->koneksi, $this->koperasi, '2026-12-05');
    }

    private function saldoAkun(array $daftar, string $kode): float
    {
        foreach ($daftar as $baris) {
            if ($baris['kode'] === $kode) {
                return $baris['saldo'];
            }
        }

        return 0.0;
    }


    private function anggotaDenganSimpanan(float $sukarela): string
    {
        $anggota = app(AnggotaService::class)->daftarkan($this->kasir, $this->koneksi, $this->koperasi, $this->unit, 'Anggota '.uniqid());
        app(SimpananService::class)->catat($this->kasir, $this->koneksi, $this->koperasi, $anggota, 'simpanan_sukarela', 'setoran', $sukarela);

        return $anggota;
    }

    private function tutup(int $tahun = 2026, ?User $siapa = null): array
    {
        // Tutup buku dijalankan setelah tahun 2026 berakhir.
        Carbon::setTestNow('2027-01-05 09:00:00');

        return app(TutupBukuService::class)->tutup($siapa ?? $this->induk, $this->koneksi, $this->koperasi, $tahun);
    }

    public function test_tutup_buku_membagi_shu_dan_neraca_tetap_seimbang(): void
    {
        $this->stokKeUnit();
        $this->jual(2);
        $this->anggotaDenganSimpanan(100000);

        $hasil = $this->tutup();

        $this->assertSame(4000.0, (float) $hasil['laba_bersih']);
        $this->assertSame(1600.0, (float) $hasil['shu']['jasa_anggota']);
        $this->assertSame(1600.0, (float) $hasil['shu']['cadangan']);
        $this->assertSame(200.0, (float) $hasil['shu']['pengurus_pengawas']);

        // Per akhir tahun yang ditutup, laba sudah dipindahkan seluruhnya sehingga laba tahun berjalan nol.
        $neraca = app(LaporanKeuanganService::class)->neraca($this->induk, $this->koneksi, $this->koperasi, '2026-12-31');

        $this->assertSame(0.0, $neraca['laba_tahun_berjalan']);
        $this->assertSame(184000.0, $neraca['total_aset']);
        $this->assertTrue($neraca['seimbang']);

        // Penutupan dilakukan Januari 2027, tetapi jurnal penutupnya bertanggal akhir tahun 2026.
        $tanggal = DB::connection($this->koneksi)->table('journal_entries')->where('reference', 'TUTUP:2026')->value('entry_date');
        $this->assertSame('2026-12-31', substr((string) $tanggal, 0, 10));
    }

    public function test_laba_rugi_tahun_yang_sudah_ditutup_tetap_menampilkan_angka_sebenarnya(): void
    {
        $this->stokKeUnit();
        $this->jual(2);
        $this->tutup();

        $labaRugi = app(LaporanKeuanganService::class)->labaRugi($this->induk, $this->koneksi, $this->koperasi, '2026-01-01', '2026-12-31');

        $this->assertSame(20000.0, $labaRugi['total_pendapatan']);
        $this->assertSame(16000.0, $labaRugi['total_beban']);
        $this->assertSame(4000.0, $labaRugi['laba_bersih']);
    }

    public function test_shu_jasa_anggota_dibagi_menurut_proporsi_simpanan(): void
    {
        $this->stokKeUnit();
        $this->jual(2);
        $kecil = $this->anggotaDenganSimpanan(100000);
        $besar = $this->anggotaDenganSimpanan(300000);

        $this->tutup();

        $bagian = DB::connection($this->koneksi)->table('member_shu')->pluck('jumlah', 'member_id');

        $this->assertSame(400.0, (float) $bagian[$kecil]);
        $this->assertSame(1200.0, (float) $bagian[$besar]);
        $this->assertSame(1600.0, (float) $bagian->sum());
    }

    public function test_tahun_yang_sudah_ditutup_tidak_bisa_ditutup_lagi(): void
    {
        $this->stokKeUnit();
        $this->jual(2);
        $this->tutup();

        $this->expectException(InvalidArgumentException::class);

        $this->tutup();
    }

    public function test_kasir_tidak_bisa_menutup_buku(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->tutup(2026, $this->kasir);
    }

    public function test_tahun_yang_belum_berakhir_tidak_bisa_ditutup(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->tutup(2027);
    }

    public function test_tahun_berjalan_tidak_bisa_ditutup_sebelum_berakhir(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(TutupBukuService::class)->tutup($this->induk, $this->koneksi, $this->koperasi, 2026);
    }

    public function test_tutup_buku_tanpa_transaksi_tidak_membagi_shu(): void
    {
        $hasil = $this->tutup();

        $this->assertSame(0.0, (float) $hasil['laba_bersih']);
        $this->assertSame([], $hasil['shu']);
        $this->assertSame(0, DB::connection($this->koneksi)->table('shu_allocations')->count());
    }
}
