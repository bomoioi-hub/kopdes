<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PosSaleService;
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
 * Menguji layar produk dan harga: tambah produk dengan harga awal, harga baru tidak boleh berlaku mundur,
 * koreksi harga pada tanggal yang sama dipakai kasir, dan akun tanpa izin produk.kelola ditolak.
 */
class ProdukWebTest extends TestCase
{
    use MenyiapkanDatabaseNasional;
    use MenyiapkanDataWilayahUji;

    private string $koneksi;

    private string $koperasi;

    private string $unit;

    private string $gudangUnit;

    private string $produk;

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
        $this->unit = $kop->tambahUnit($this->koneksi, $this->koperasi, self::UJI_UNIT, self::UJI_DESA, 'Unit Uji');
        $kop->tambahKoperasi($this->koneksi, self::UJI_INDUK_LAIN, 'Kopdes Lain', '12');

        $katalog = app(ProductCatalogService::class);
        $this->gudangUnit = $katalog->tambahGudang($this->koneksi, $this->koperasi, 'Gudang Unit', $this->unit);
        $this->produk = $katalog->tambahProduk($this->koneksi, $this->koperasi, 'BRG-001', 'Beras', null, 'kg');
        $katalog->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 10000, '2026-01-01');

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

    public function test_menu_produk_hanya_untuk_koperasi_induk(): void
    {
        $this->actingAs($this->induk)->get('/dashboard')->assertSee(route('produk.pilih'));
        $this->actingAs($this->kasir)->get('/dashboard')->assertDontSee(route('produk.pilih'));
    }

    public function test_daftar_produk_menampilkan_harga_berlaku_dan_harga_terjadwal(): void
    {
        app(ProductCatalogService::class)->tetapkanHarga($this->koneksi, $this->koperasi, $this->produk, 12500, '2026-12-10');

        $this->actingAs($this->induk)->get(route('produk.daftar', self::UJI_INDUK))
            ->assertOk()
            ->assertSee('Beras')
            ->assertSee('10.000,00')
            ->assertSee('12.500,00 mulai 10/12/2026', false);
    }

    public function test_menambah_produk_beserta_harga_awal_dan_barcode(): void
    {
        $this->actingAs($this->induk)->post(route('produk.simpan', self::UJI_INDUK), [
            'kode' => 'BRG-002', 'nama' => 'Gula Pasir', 'satuan' => 'kg', 'harga' => 18000, 'barcode' => '8991234567890',
        ])->assertRedirect();

        $db = DB::connection($this->koneksi);
        $id = $db->table('products')->where('code', 'BRG-002')->value('id');
        $this->assertNotNull($id);
        $this->assertSame(18000.0, (float) $db->table('product_prices')->where('product_id', $id)->value('price'));
        $this->assertSame('2026-12-05', substr((string) $db->table('product_prices')->where('product_id', $id)->value('effective_from'), 0, 10));
        $this->assertTrue($db->table('product_barcodes')->where('barcode', '8991234567890')->exists());
    }

    public function test_kode_produk_ganda_ditolak_tanpa_meninggalkan_data_setengah_jadi(): void
    {
        $this->actingAs($this->induk)->post(route('produk.simpan', self::UJI_INDUK), [
            'kode' => 'BRG-001', 'nama' => 'Beras Lain', 'satuan' => 'kg', 'harga' => 9000,
        ])->assertSessionHasErrors('produk');

        $this->assertSame(1, DB::connection($this->koneksi)->table('products')->count());
    }

    public function test_barcode_ganda_membatalkan_seluruh_penambahan_produk(): void
    {
        app(ProductCatalogService::class)->tambahBarcode($this->koneksi, $this->koperasi, $this->produk, '111');

        $this->actingAs($this->induk)->post(route('produk.simpan', self::UJI_INDUK), [
            'kode' => 'BRG-003', 'nama' => 'Minyak', 'satuan' => 'liter', 'harga' => 17000, 'barcode' => '111',
        ])->assertSessionHasErrors('produk');

        $this->assertFalse(DB::connection($this->koneksi)->table('products')->where('code', 'BRG-003')->exists());
    }

    public function test_harga_baru_tidak_boleh_berlaku_mundur(): void
    {
        $this->actingAs($this->induk)->post(route('produk.harga', [self::UJI_INDUK, $this->produk]), [
            'harga' => 9000, 'berlaku_dari' => '2026-12-01',
        ])->assertSessionHasErrors('berlaku_dari');

        $this->assertSame(1, DB::connection($this->koneksi)->table('product_prices')->where('product_id', $this->produk)->count());
    }

    public function test_koreksi_harga_pada_tanggal_yang_sama_dipakai_kasir(): void
    {
        $this->actingAs($this->induk)->post(route('produk.harga', [self::UJI_INDUK, $this->produk]), ['harga' => 11000, 'berlaku_dari' => '2026-12-05']);
        $this->actingAs($this->induk)->post(route('produk.harga', [self::UJI_INDUK, $this->produk]), ['harga' => 11500, 'berlaku_dari' => '2026-12-05'])
            ->assertRedirect(route('produk.tampil', [self::UJI_INDUK, $this->produk]));

        app(StockService::class)->catat($this->koneksi, $this->koperasi, $this->gudangUnit, $this->produk, 10, 'masuk', 'Stok awal');
        $idJual = app(PosSaleService::class)->buatTransaksi(
            $this->koneksi, $this->koperasi, $this->unit, $this->gudangUnit, $this->kasir, 'KUNCI-HARGA', [['product_id' => $this->produk, 'quantity' => 1]], [['method' => 'tunai', 'amount' => 11500]]
        );

        $this->assertSame(11500.0, (float) DB::connection($this->koneksi)->table('sales')->where('id', $idJual)->value('total'));
        $this->assertSame(1, DB::connection($this->koneksi)->table('product_prices')->where('product_id', $this->produk)->whereDate('effective_from', '2026-12-05')->count());

        // Nilai yang dikoreksi tetap terlacak di jejak audit.
        $koreksi = DB::connection('kopdes_national')->table('audit_log')->where('aksi', 'koreksi_harga')->first();
        $this->assertNotNull($koreksi);
        $this->assertStringContainsString('11000', (string) $koreksi->rincian);
    }

    public function test_menambah_kategori_dan_barcode(): void
    {
        $this->actingAs($this->induk)->post(route('produk.kategori', self::UJI_INDUK), ['nama' => 'Sembako'])->assertRedirect(route('produk.daftar', self::UJI_INDUK));
        $this->actingAs($this->induk)->post(route('produk.barcode', [self::UJI_INDUK, $this->produk]), ['barcode' => '8990001'])->assertRedirect();

        $this->assertTrue(DB::connection($this->koneksi)->table('product_categories')->where('name', 'Sembako')->exists());
        $this->actingAs($this->induk)->get(route('produk.tampil', [self::UJI_INDUK, $this->produk]))->assertSee('8990001');
    }

    public function test_akun_tanpa_izin_produk_ditolak(): void
    {
        $this->actingAs($this->kasir)->get(route('produk.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->indukLain)->get(route('produk.daftar', self::UJI_INDUK))->assertForbidden();
        $this->actingAs($this->indukLain)->post(route('produk.harga', [self::UJI_INDUK, $this->produk]), ['harga' => 1, 'berlaku_dari' => '2026-12-05'])->assertForbidden();

        $this->assertSame(1, DB::connection($this->koneksi)->table('product_prices')->where('product_id', $this->produk)->count());
    }

    public function test_produk_koperasi_lain_tidak_bisa_dibuka_lewat_alamat_sendiri(): void
    {
        $this->actingAs($this->indukLain)->get(route('produk.tampil', [self::UJI_INDUK_LAIN, $this->produk]))->assertNotFound();
        $this->actingAs($this->indukLain)->post(route('produk.harga', [self::UJI_INDUK_LAIN, $this->produk]), ['harga' => 1, 'berlaku_dari' => '2026-12-05'])->assertNotFound();
    }
}
