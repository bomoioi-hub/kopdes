<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Master produk, kategori, barcode, harga, pemasok, dan gudang untuk satu koperasi,
 * di database regional.
 *
 * Aturan utama:
 * - Semua data hanya boleh dipakai oleh koperasi pemiliknya. Kategori atau produk milik
 *   koperasi lain ditolak, walaupun berada di database regional yang sama.
 * - Kode produk, barcode, nama kategori, dan nama pemasok unik per koperasi.
 * - Harga tidak boleh negatif.
 * - Gudang milik koperasi induk, atau milik satu unit di bawahnya.
 */
class ProductCatalogService
{
    public function tambahKategori(string $connection, string $cooperativeId, string $nama): int
    {
        $db = $this->pastikanKoperasi($connection, $cooperativeId);

        if ($db->table('product_categories')->where('cooperative_id', $cooperativeId)->where('name', $nama)->exists()) {
            throw new InvalidArgumentException('Kategori dengan nama ini sudah ada.');
        }

        return $db->table('product_categories')->insertGetId([
            'cooperative_id' => $cooperativeId,
            'name' => $nama,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Membuat produk beserta satuan dasarnya (misalnya pcs).
     */
    public function tambahProduk(
        string $connection,
        string $cooperativeId,
        string $kode,
        string $nama,
        ?int $kategoriId,
        string $satuanDasar = 'pcs'
    ): string {
        $db = $this->pastikanKoperasi($connection, $cooperativeId);

        if ($kategoriId !== null) {
            $kategoriMilikKoperasi = $db->table('product_categories')
                ->where('id', $kategoriId)
                ->where('cooperative_id', $cooperativeId)
                ->exists();

            if (! $kategoriMilikKoperasi) {
                throw new InvalidArgumentException('Kategori tidak ditemukan di koperasi ini.');
            }
        }

        if ($db->table('products')->where('cooperative_id', $cooperativeId)->where('code', $kode)->exists()) {
            throw new InvalidArgumentException('Kode produk sudah dipakai di koperasi ini.');
        }

        $id = (string) Str::uuid();

        $db->table('products')->insert([
            'id' => $id,
            'cooperative_id' => $cooperativeId,
            'product_category_id' => $kategoriId,
            'code' => $kode,
            'name' => $nama,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $db->table('product_units')->insert([
            'product_id' => $id,
            'name' => $satuanDasar,
            'conversion_to_base' => 1,
            'is_base' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function tambahBarcode(string $connection, string $cooperativeId, string $productId, string $barcode): int
    {
        $db = $this->pastikanKoperasi($connection, $cooperativeId);

        $produkMilikKoperasi = $db->table('products')
            ->where('id', $productId)
            ->where('cooperative_id', $cooperativeId)
            ->exists();

        if (! $produkMilikKoperasi) {
            throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
        }

        if ($db->table('product_barcodes')->where('cooperative_id', $cooperativeId)->where('barcode', $barcode)->exists()) {
            throw new InvalidArgumentException('Barcode ini sudah terdaftar di koperasi ini.');
        }

        return $db->table('product_barcodes')->insertGetId([
            'cooperative_id' => $cooperativeId,
            'product_id' => $productId,
            'barcode' => $barcode,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function tetapkanHarga(string $connection, string $cooperativeId, string $productId, float $harga, string $berlakuDari): int
    {
        $db = $this->pastikanKoperasi($connection, $cooperativeId);

        if ($harga < 0) {
            throw new InvalidArgumentException('Harga tidak boleh negatif.');
        }

        $produkMilikKoperasi = $db->table('products')
            ->where('id', $productId)
            ->where('cooperative_id', $cooperativeId)
            ->exists();

        if (! $produkMilikKoperasi) {
            throw new InvalidArgumentException('Produk tidak ditemukan di koperasi ini.');
        }

        // Satu produk hanya punya satu harga per tanggal berlaku. Menetapkan ulang harga untuk tanggal yang sama
        // berarti mengoreksinya, sehingga nilai lama diganti. Pencatatan jejak audit dilakukan oleh pemanggil.
        $ada = $db->table('product_prices')
            ->where('product_id', $productId)
            ->whereDate('effective_from', $berlakuDari)
            ->value('id');

        if ($ada !== null) {
            $db->table('product_prices')->where('id', $ada)->update(['price' => $harga, 'updated_at' => now()]);

            return (int) $ada;
        }

        return $db->table('product_prices')->insertGetId([
            'product_id' => $productId,
            'price' => $harga,
            'effective_from' => $berlakuDari,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function tambahPemasok(string $connection, string $cooperativeId, string $nama, ?string $telepon = null): string
    {
        $db = $this->pastikanKoperasi($connection, $cooperativeId);

        if ($db->table('suppliers')->where('cooperative_id', $cooperativeId)->where('name', $nama)->exists()) {
            throw new InvalidArgumentException('Pemasok dengan nama ini sudah ada.');
        }

        $id = (string) Str::uuid();

        $db->table('suppliers')->insert([
            'id' => $id,
            'cooperative_id' => $cooperativeId,
            'name' => $nama,
            'phone' => $telepon,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * Gudang utama koperasi (unitId null), atau gudang milik satu unit di bawah koperasi itu.
     */
    public function tambahGudang(string $connection, string $cooperativeId, string $nama, ?string $unitId = null): string
    {
        $db = $this->pastikanKoperasi($connection, $cooperativeId);

        if ($unitId !== null) {
            $unitMilikKoperasi = $db->table('cooperative_units')
                ->where('id', $unitId)
                ->where('cooperative_id', $cooperativeId)
                ->exists();

            if (! $unitMilikKoperasi) {
                throw new InvalidArgumentException('Unit tidak berada di bawah koperasi ini.');
            }
        }

        $id = (string) Str::uuid();

        $db->table('warehouses')->insert([
            'id' => $id,
            'cooperative_id' => $cooperativeId,
            'cooperative_unit_id' => $unitId,
            'name' => $nama,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function pastikanKoperasi(string $connection, string $cooperativeId): \Illuminate\Database\Connection
    {
        $db = DB::connection($connection);

        if (! $db->table('cooperatives')->where('id', $cooperativeId)->exists()) {
            throw new InvalidArgumentException('Koperasi tidak ditemukan.');
        }

        return $db;
    }
}
