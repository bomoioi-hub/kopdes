<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Menentukan menu yang boleh tampil untuk seorang pengguna, berdasarkan izin yang dimilikinya.
 *
 * Menu hanya memudahkan navigasi. Pemeriksaan izin yang sebenarnya tetap dilakukan
 * oleh setiap layanan dan controller saat halaman dibuka.
 */
class MenuService
{
    private const NATIONAL_CONNECTION = 'kopdes_national';

    public function __construct(private AccessChecker $access)
    {
    }

    /**
     * Kelompok menu di tampilan, mengikuti alur kerja koperasi. Kuncinya label menu dari untukPengguna().
     */
    private const TAMPILAN = [
        'Laporan Nasional' => ['Laporan', 'landmark', 'Angka gabungan seluruh provinsi'],
        'Laporan Regional' => ['Laporan', 'map', 'Penjualan dan stok per provinsi'],
        'Laporan Keuangan' => ['Laporan', 'book-open-text', 'Neraca dan laba rugi koperasi induk'],
        'Kasir Unit' => ['Toko', 'shopping-basket', 'Catat penjualan, tetap jalan saat offline'],
        'Penjualan & Retur' => ['Toko', 'receipt', 'Riwayat penjualan, retur, dan pembatalan'],
        'Produk & Harga' => ['Barang', 'tag', 'Daftar barang dan harga jual yang berlaku'],
        'Pengadaan' => ['Barang', 'package-plus', 'Pesanan ke pemasok dan penerimaan gudang'],
        'Distribusi' => ['Barang', 'truck', 'Surat jalan dari gudang induk ke unit'],
        'Jatah Stok' => ['Barang', 'gauge', 'Batas jual unit dan pengajuan kenaikan'],
        'Stok Opname' => ['Barang', 'clipboard-check', 'Hitung fisik gudang dan koreksi selisih'],
        'Anggota & Simpanan' => ['Koperasi', 'users', 'Anggota unit dan saldo simpanannya'],
        'Tutup Buku & SHU' => ['Koperasi', 'book-lock', 'Tutup tahun buku dan bagi SHU'],
    ];

    private const URUTAN_KELOMPOK = ['Laporan', 'Toko', 'Barang', 'Koperasi'];

    /**
     * Mengelompokkan menu untuk bilah samping dan beranda. Menu yang tidak dikenal masuk kelompok "Lainnya".
     *
     * @param  array<int, array{label: string, url: string}>  $menu
     * @return array<int, array{judul: string, butir: array<int, array{label: string, url: string, ikon: string, keterangan: string}>}>
     */
    public static function kelompokkan(array $menu): array
    {
        $kelompok = [];

        foreach ($menu as $item) {
            [$judul, $ikon, $keterangan] = self::TAMPILAN[$item['label']] ?? ['Lainnya', 'chevron-right', ''];
            $kelompok[$judul][] = $item + ['ikon' => $ikon, 'keterangan' => $keterangan];
        }

        $hasil = [];

        foreach ([...self::URUTAN_KELOMPOK, 'Lainnya'] as $judul) {
            if (isset($kelompok[$judul])) {
                $hasil[] = ['judul' => $judul, 'butir' => $kelompok[$judul]];
            }
        }

        return $hasil;
    }

    /**
     * @return array<int, array{label: string, url: string}>
     */
    public function untukPengguna(User $pengguna): array
    {
        if ($pengguna->status !== 'aktif') {
            return [];
        }

        $menu = [];

        if ($this->access->can($pengguna, 'laporan.nasional.lihat', 'national')) {
            $menu[] = ['label' => 'Laporan Nasional', 'url' => route('laporan.nasional')];
        }

        if ($this->provinsiRegional($pengguna) !== []) {
            $menu[] = ['label' => 'Laporan Regional', 'url' => route('laporan.regional')];
        }

        if ($this->organisasiKeuangan($pengguna) !== []) {
            $menu[] = ['label' => 'Laporan Keuangan', 'url' => route('laporan.keuangan')];
        }

        if ($this->cakupanDenganIzin($pengguna, 'organization', 'penjualan.buat') !== []) {
            $menu[] = ['label' => 'Kasir Unit', 'url' => route('lokal.kasir')];
        }

        if ($this->cakupanDenganIzin($pengguna, 'organization', 'anggota.kelola') !== []) {
            $menu[] = ['label' => 'Anggota & Simpanan', 'url' => route('anggota.pilih')];
        }

        if ($this->cakupanDenganIzin($pengguna, 'organization', 'produk.kelola') !== []) {
            $menu[] = ['label' => 'Produk & Harga', 'url' => route('produk.pilih')];
        }

        if ($this->cakupanDenganIzin($pengguna, 'organization', 'pengadaan.kelola') !== []) {
            $menu[] = ['label' => 'Pengadaan', 'url' => route('pengadaan.pilih')];
        }

        if ($this->organisasiDenganIzin($pengguna, ['distribusi.kelola', 'stok.terima']) !== []) {
            $menu[] = ['label' => 'Distribusi', 'url' => route('distribusi.pilih')];
        }

        if ($this->organisasiDenganIzin($pengguna, ['penjualan.retur', 'penjualan.batalkan']) !== []) {
            $menu[] = ['label' => 'Penjualan & Retur', 'url' => route('penjualan.pilih')];
        }

        if ($this->cakupanDenganIzin($pengguna, 'organization', 'stok.opname') !== []) {
            $menu[] = ['label' => 'Stok Opname', 'url' => route('opname.pilih')];
        }

        if ($this->organisasiDenganIzin($pengguna, ['batas.tetapkan', 'stok.setujui_kenaikan_jatah', 'stok.ajukan_kenaikan_jatah']) !== []) {
            $menu[] = ['label' => 'Jatah Stok', 'url' => route('jatah.pilih')];
        }

        if ($this->cakupanDenganIzin($pengguna, 'organization', 'keuangan.tutup_buku') !== []) {
            $menu[] = ['label' => 'Tutup Buku & SHU', 'url' => route('tutup-buku.pilih')];
        }

        return $menu;
    }

    /**
     * Kode provinsi tempat pengguna memiliki izin laporan.regional.lihat.
     *
     * @return array<int, string>
     */
    public function provinsiRegional(User $pengguna): array
    {
        if ($pengguna->status !== 'aktif') {
            return [];
        }

        return $this->cakupanDenganIzin($pengguna, 'regional', 'laporan.regional.lihat');
    }

    /**
     * Id organisasi tempat pengguna memiliki izin keuangan.lihat secara langsung.
     *
     * @return array<int, string>
     */
    public function organisasiKeuangan(User $pengguna): array
    {
        if ($pengguna->status !== 'aktif') {
            return [];
        }

        return $this->cakupanDenganIzin($pengguna, 'organization', 'keuangan.lihat');
    }

    /**
     * Id organisasi tempat pengguna memiliki salah satu izin yang diminta secara langsung.
     *
     * @param  array<int, string>  $izin
     * @return array<int, string>
     */
    public function organisasiDenganIzin(User $pengguna, array $izin): array
    {
        if ($pengguna->status !== 'aktif') {
            return [];
        }

        $hasil = [];

        foreach ($izin as $i) {
            $hasil = array_merge($hasil, $this->cakupanDenganIzin($pengguna, 'organization', $i));
        }

        return array_values(array_unique($hasil));
    }

    /**
     * @return array<int, string>
     */
    private function cakupanDenganIzin(User $pengguna, string $scopeType, string $izin): array
    {
        return DB::connection(self::NATIONAL_CONNECTION)
            ->table('user_roles as ur')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $pengguna->id)
            ->where('ur.scope_type', $scopeType)
            ->where('p.name', $izin)
            ->orderBy('ur.scope_code')
            ->pluck('ur.scope_code')
            ->unique()
            ->values()
            ->all();
    }
}
