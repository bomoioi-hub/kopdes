<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PengadaanService;
use App\Services\ProductCatalogService;
use App\Services\RegionalCooperativeService;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MenyiapkanDataWilayahUji;
use Tests\Support\MenyiapkanDatabaseNasional;
use Tests\TestCase;

/**
 * Menguji layar pengadaan: membuat pesanan, menerima barang ke gudang induk, membatalkan,
 * menambah pemasok, dan penolakan untuk akun tanpa izin pengadaan.kelola.
 */
class PengadaanWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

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

        $kop = app(RegionalCooperativeService::class);
        $this->koperasi = $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK, 'Kopdes Uji', '12');
        $unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');

        $katalog = app(ProductCatalogService::class);
        $this->gudangInduk = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Induk');
        $this->gudangUnit = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $this->pemasok = $katalog->tambahPemasok($this->koneksi, $this->koperasi, 'CV Tani Makmur');

        $id = $this->akunUji('Induk Uji');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK);
        $this->induk = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Kasir Uji');
        $this->beriPeranUji($id, 'admin_unit', 'organization', self::UJI_UNIT);
        $this->kasir = User::on('kopdes_national')->find($id);

        $id = $this->akunUji('Induk Lain');
        $this->beriPeranUji($id, 'admin_kopdes_induk', 'organization', self::UJI_INDUK_LAIN);
        $this->indukLain = User::on('kopdes_national')->find($id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pesananUji(float $jumlah = 10): string
    {
        return app(PengadaanService::class)->buatPesanan($this->induk, $this->koneksi, $this->koperasi, $this->pemasok, [
            ['product_id' => $this->produk, 'quantity' => $jumlah, 'unit_cost' => 8000],
        ]);
    }

    private function itemPesanan(string $pesanan): int
    {
        return (int) DB::connection($this->koneksi)->table('purchase_order_items')->where('purchase_order_id', $pesanan)->value('id');
    }

    public function test_menu_pengadaan_hanya_untuk_koperasi_induk(): void
    {
        $this->actingAs($this->induk)->get('/dashboard')->assertSee(route('pengadaan.pilih'));
        $this->actingAs($this->kasir)->get('/dashboard')->assertDontSee(route('pengadaan.pilih'));
        $this->actingAs($this->induk)->get(route('pengadaan.pilih'))->assertRedirect(route('pengadaan.daftar', self::UJI_INDUK));
    }

    public function test_membuat_pesanan_dari_layar_hanya_memakai_baris_yang_diisi(): void
    {
        $produkLain = app(ProductCatalogService::class)->tambahProduk($this->koneksi, $this->koperasi, 'BRG-002', 'Gula', null, 'kg');

        $this->actingAs($this->induk)->post(route('pengadaan.simpan', self::UJI_INDUK), [
            'supplier_id' => $this->pemasok,
            'barang' => [
                $this->produk => ['jumlah' => 20, 'harga' => 8000],
                $produkLain => ['jumlah' => '', 'harga' => ''],
            ],
        ])->assertRedirect();

        $pesanan = DB::connection($this->koneksi)->table('purchase_orders')->where('cooperative_id', $this->koperasi)->first();
        $this->assertNotNull($pesanan);
        $this->assertSame(1, DB::connection($this->koneksi)->table('purchase_order_items')->where('purchase_order_id', $pesanan->id)->count());

        $this->actingAs($this->induk)->get(route('pengadaan.daftar', self::UJI_INDUK))
            ->assertOk()
            ->assertSee('CV Tani Makmur')
            ->assertSee('160.000,00');
    }

    public function test_pesanan_tanpa_barang_ditolak(): void
    {
        $this->actingAs($this->induk)->post(route('pengadaan.simpan', self::UJI_INDUK), [
            'supplier_id' => $this->pemasok,
            'barang' => [$this->produk => ['jumlah' => '', 'harga' => '']],
        ])->assertSessionHasErrors('pesanan');

        $this->assertSame(0, DB::connection($this->koneksi)->table('purchase_orders')->count());
    }

    public function test_menerima_sebagian_lalu_seluruhnya_menambah_stok_gudang_induk(): void
    {
        $pesanan = $this->pesananUji(10);
        $item = $this->itemPesanan($pesanan);

        $this->actingAs($this->induk)->post(route('pengadaan.terima', [self::UJI_INDUK, $pesanan]), [
            'gudang_id' => $this->gudangInduk,
            'terima' => [$item => ['jumlah' => 4, 'kode_batch' => 'B-1', 'kedaluwarsa' => '2027-06-30']],
        ])->assertRedirect(route('pengadaan.tampil', [self::UJI_INDUK, $pesanan]));

        $this->assertSame('sebagian', DB::connection($this->koneksi)->table('purchase_orders')->where('id', $pesanan)->value('status'));
        $this->assertSame(4.0, app(StockService::class)->saldo($this->koneksi, $this->gudangInduk, $this->produk));

        $this->actingAs($this->induk)->post(route('pengadaan.terima', [self::UJI_INDUK, $pesanan]), [
            'gudang_id' => $this->gudangInduk,
            'terima' => [$item => ['jumlah' => 6, 'kode_batch' => 'B-2']],
        ]);

        $this->assertSame('diterima', DB::connection($this->koneksi)->table('purchase_orders')->where('id', $pesanan)->value('status'));
        $this->assertSame(10.0, app(StockService::class)->saldo($this->koneksi, $this->gudangInduk, $this->produk));
    }

    public function test_terima_melebihi_sisa_pesanan_ditolak(): void
    {
        $pesanan = $this->pesananUji(10);

        $this->actingAs($this->induk)->post(route('pengadaan.terima', [self::UJI_INDUK, $pesanan]), [
            'gudang_id' => $this->gudangInduk,
            'terima' => [$this->itemPesanan($pesanan) => ['jumlah' => 11, 'kode_batch' => 'B-1']],
        ])->assertSessionHasErrors('terima');

        $this->assertSame(0.0, app(StockService::class)->saldo($this->koneksi, $this->gudangInduk, $this->produk));
    }

    public function test_barang_tidak_bisa_diterima_di_gudang_unit(): void
    {
        $pesanan = $this->pesananUji(10);

        $this->actingAs($this->induk)->post(route('pengadaan.terima', [self::UJI_INDUK, $pesanan]), [
            'gudang_id' => $this->gudangUnit,
            'terima' => [$this->itemPesanan($pesanan) => ['jumlah' => 5, 'kode_batch' => 'B-1']],
        ])->assertSessionHasErrors('terima');
    }

    public function test_membatalkan_pesanan_yang_belum_diterima(): void
    {
        $pesanan = $this->pesananUji();

        $this->actingAs($this->induk)->post(route('pengadaan.batal', [self::UJI_INDUK, $pesanan]))
            ->assertRedirect(route('pengadaan.tampil', [self::UJI_INDUK, $pesanan]));

        $this->assertSame('dibatalkan', DB::connection($this->koneksi)->table('purchase_orders')->where('id', $pesanan)->value('status'));
    }

    public function test_menambah_pemasok_dan_nama_ganda_ditolak(): void
    {
        $this->actingAs($this->induk)->post(route('pengadaan.pemasok', self::UJI_INDUK), ['nama' => 'UD Sumber Rezeki', 'telepon' => '0612345'])
            ->assertRedirect(route('pengadaan.daftar', self::UJI_INDUK));
        $this->assertTrue(DB::connection($this->koneksi)->table('suppliers')->where('name', 'UD Sumber Rezeki')->exists());

        $this->actingAs($this->induk)->post(route('pengadaan.pemasok', self::UJI_INDUK), ['nama' => 'CV Tani Makmur'])
            ->assertSessionHasErrors('pemasok');
    }

    public function test_akun_tanpa_izin_pengadaan_ditolak(): void
    {
        $pesanan = $this->pesananUji();

        $this->actingAs($this->kasir)->get(route('pengadaan.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->indukLain)->get(route('pengadaan.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->indukLain)->get(route('pengadaan.tampil', [self::UJI_INDUK, $pesanan]))->assertForbidden();
        $this->actingAs($this->indukLain)->post(route('pengadaan.pemasok', self::UJI_INDUK), ['nama' => 'Pemasok Penyusup'])->assertForbidden();

        $this->assertFalse(DB::connection($this->koneksi)->table('suppliers')->where('name', 'Pemasok Penyusup')->exists());
    }

    public function test_pesanan_koperasi_lain_tidak_bisa_dibuka_lewat_alamat_sendiri(): void
    {
        $pesanan = $this->pesananUji();

        $this->actingAs($this->indukLain)->get(route('pengadaan.tampil', [self::UJI_INDUK_LAIN, $pesanan]))->assertNotFound();
        $this->actingAs($this->indukLain)->post(route('pengadaan.batal', [self::UJI_INDUK_LAIN, $pesanan]))->assertNotFound();

        $this->assertSame('dipesan', DB::connection($this->koneksi)->table('purchase_orders')->where('id', $pesanan)->value('status'));
    }
}
