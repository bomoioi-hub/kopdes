<?php

use App\Http\Controllers\AnggotaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DistribusiController;
use App\Http\Controllers\KasirLokalController;
use App\Http\Controllers\ImporPaketController;
use App\Http\Controllers\JatahStokController;
use App\Http\Controllers\KunciController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PengadaanController;
use App\Http\Controllers\PenjualanController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\StokOpnameController;
use App\Http\Controllers\TutupBukuController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::get('/masuk', [AuthController::class, 'showLogin'])->middleware('guest')->name('login');
// Batas percobaan login: 5 kali per menit per alamat, untuk menghambat tebak kata sandi.
Route::post('/masuk', [AuthController::class, 'login'])->middleware(['guest', 'throttle:5,1']);
Route::post('/keluar', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware('auth')->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/lokal/kasir', [KasirLokalController::class, 'index'])->name('lokal.kasir');
    Route::post('/lokal/kasir/jual', [KasirLokalController::class, 'jual'])->name('lokal.kasir.jual');
    Route::post('/lokal/kasir/segarkan', [KasirLokalController::class, 'segarkan'])->name('lokal.kasir.segarkan');
    Route::post('/lokal/kasir/sinkron', [KasirLokalController::class, 'sinkron'])->name('lokal.kasir.sinkron');

    Route::get('/impor/{organisasi}', [ImporPaketController::class, 'index'])
        ->whereUuid('organisasi')->name('impor.daftar');
    Route::get('/impor/{organisasi}/{paket}', [ImporPaketController::class, 'tandaTerima'])
        ->whereUuid(['organisasi', 'paket'])->name('impor.tanda-terima');

    Route::get('/kunci/{organisasi}', [KunciController::class, 'index'])
        ->whereUuid('organisasi')->name('kunci.daftar');
    Route::post('/kunci/{organisasi}/cabut', [KunciController::class, 'cabut'])
        ->whereUuid('organisasi')->name('kunci.cabut');
    Route::post('/kunci/{organisasi}/bukti', [KunciController::class, 'simpanBukti'])
        ->whereUuid('organisasi')->name('kunci.bukti');

    Route::get('/laporan/nasional', [LaporanController::class, 'nasional'])->name('laporan.nasional');
    Route::get('/laporan/regional', [LaporanController::class, 'regionalDaftar'])->name('laporan.regional');
    Route::get('/laporan/regional/{provinsi}', [LaporanController::class, 'regional'])
        ->whereAlphaNumeric('provinsi')->name('laporan.regional.tampil');
    Route::get('/laporan/nasional/csv', [LaporanController::class, 'nasionalCsv'])->name('laporan.nasional.csv');
    Route::get('/laporan/regional/{provinsi}/csv', [LaporanController::class, 'regionalCsv'])->name('laporan.regional.csv');
    Route::get('/laporan/regional/{provinsi}/peta', [LaporanController::class, 'peta'])->name('laporan.regional.peta');
    Route::get('/laporan/keuangan', [LaporanController::class, 'keuanganDaftar'])->name('laporan.keuangan');
    Route::get('/laporan/keuangan/{organisasi}', [LaporanController::class, 'keuangan'])
        ->whereUuid('organisasi')->name('laporan.keuangan.tampil');

    // Keanggotaan dan simpanan di unit (izin anggota.kelola).
    Route::get('/anggota', [AnggotaController::class, 'pilih'])->name('anggota.pilih');
    Route::get('/anggota/{organisasi}', [AnggotaController::class, 'index'])->whereUuid('organisasi')->name('anggota.daftar');
    Route::post('/anggota/{organisasi}', [AnggotaController::class, 'simpan'])->whereUuid('organisasi')->name('anggota.simpan');
    Route::get('/anggota/{organisasi}/{anggota}', [AnggotaController::class, 'tampil'])->whereUuid(['organisasi', 'anggota'])->name('anggota.tampil');
    Route::post('/anggota/{organisasi}/{anggota}/simpanan', [AnggotaController::class, 'catatSimpanan'])->whereUuid(['organisasi', 'anggota'])->name('anggota.simpanan');
    Route::post('/anggota/{organisasi}/{anggota}/nonaktifkan', [AnggotaController::class, 'nonaktifkan'])->whereUuid(['organisasi', 'anggota'])->name('anggota.nonaktifkan');

    // Pengadaan koperasi induk (izin pengadaan.kelola).
    Route::get('/pengadaan', [PengadaanController::class, 'pilih'])->name('pengadaan.pilih');
    Route::get('/pengadaan/{organisasi}', [PengadaanController::class, 'index'])->whereUuid('organisasi')->name('pengadaan.daftar');
    Route::post('/pengadaan/{organisasi}', [PengadaanController::class, 'simpan'])->whereUuid('organisasi')->name('pengadaan.simpan');
    Route::post('/pengadaan/{organisasi}/pemasok', [PengadaanController::class, 'simpanPemasok'])->whereUuid('organisasi')->name('pengadaan.pemasok');
    Route::get('/pengadaan/{organisasi}/{pesanan}', [PengadaanController::class, 'tampil'])->whereUuid(['organisasi', 'pesanan'])->name('pengadaan.tampil');
    Route::post('/pengadaan/{organisasi}/{pesanan}/terima', [PengadaanController::class, 'terima'])->whereUuid(['organisasi', 'pesanan'])->name('pengadaan.terima');
    Route::post('/pengadaan/{organisasi}/{pesanan}/batal', [PengadaanController::class, 'batal'])->whereUuid(['organisasi', 'pesanan'])->name('pengadaan.batal');

    // Distribusi: induk mengirim surat jalan (distribusi.kelola), unit mencatat penerimaan (stok.terima).
    Route::get('/distribusi', [DistribusiController::class, 'pilih'])->name('distribusi.pilih');
    Route::get('/distribusi/{organisasi}', [DistribusiController::class, 'index'])->whereUuid('organisasi')->name('distribusi.daftar');
    Route::post('/distribusi/{organisasi}', [DistribusiController::class, 'kirim'])->whereUuid('organisasi')->name('distribusi.kirim');
    Route::get('/distribusi/{organisasi}/{surat}', [DistribusiController::class, 'tampil'])->whereUuid(['organisasi', 'surat'])->name('distribusi.tampil');
    Route::post('/distribusi/{organisasi}/{surat}/terima', [DistribusiController::class, 'terima'])->whereUuid(['organisasi', 'surat'])->name('distribusi.terima');

    // Produk, kategori, barcode, dan harga jual koperasi induk (izin produk.kelola).
    Route::get('/produk', [ProdukController::class, 'pilih'])->name('produk.pilih');
    Route::get('/produk/{organisasi}', [ProdukController::class, 'index'])->whereUuid('organisasi')->name('produk.daftar');
    Route::post('/produk/{organisasi}', [ProdukController::class, 'simpan'])->whereUuid('organisasi')->name('produk.simpan');
    Route::post('/produk/{organisasi}/kategori', [ProdukController::class, 'simpanKategori'])->whereUuid('organisasi')->name('produk.kategori');
    Route::get('/produk/{organisasi}/{produk}', [ProdukController::class, 'tampil'])->whereUuid(['organisasi', 'produk'])->name('produk.tampil');
    Route::post('/produk/{organisasi}/{produk}/harga', [ProdukController::class, 'harga'])->whereUuid(['organisasi', 'produk'])->name('produk.harga');
    Route::post('/produk/{organisasi}/{produk}/barcode', [ProdukController::class, 'barcode'])->whereUuid(['organisasi', 'produk'])->name('produk.barcode');

    // Jatah stok unit: induk menetapkan batas dan memutuskan pengajuan, unit mengajukan kenaikan.
    Route::get('/jatah', [JatahStokController::class, 'pilih'])->name('jatah.pilih');
    Route::get('/jatah/{organisasi}', [JatahStokController::class, 'index'])->whereUuid('organisasi')->name('jatah.daftar');
    Route::post('/jatah/{organisasi}/batas', [JatahStokController::class, 'batas'])->whereUuid('organisasi')->name('jatah.batas');
    Route::post('/jatah/{organisasi}/ajukan', [JatahStokController::class, 'ajukan'])->whereUuid('organisasi')->name('jatah.ajukan');
    Route::post('/jatah/{organisasi}/pengajuan/{pengajuan}', [JatahStokController::class, 'putuskan'])->whereUuid(['organisasi', 'pengajuan'])->name('jatah.putuskan');

    // Stok opname di gudang unit (izin stok.opname).
    Route::get('/opname', [StokOpnameController::class, 'pilih'])->name('opname.pilih');
    Route::get('/opname/{organisasi}', [StokOpnameController::class, 'index'])->whereUuid('organisasi')->name('opname.daftar');
    Route::post('/opname/{organisasi}', [StokOpnameController::class, 'mulai'])->whereUuid('organisasi')->name('opname.mulai');
    Route::get('/opname/{organisasi}/{opname}', [StokOpnameController::class, 'tampil'])->whereUuid(['organisasi', 'opname'])->name('opname.tampil');
    Route::post('/opname/{organisasi}/{opname}/hitung', [StokOpnameController::class, 'hitung'])->whereUuid(['organisasi', 'opname'])->name('opname.hitung');
    Route::post('/opname/{organisasi}/{opname}/selesai', [StokOpnameController::class, 'selesai'])->whereUuid(['organisasi', 'opname'])->name('opname.selesai');

    // Penjualan, retur sebagian (unit, penjualan.retur), dan pembatalan (induk, penjualan.batalkan).
    Route::get('/penjualan', [PenjualanController::class, 'pilih'])->name('penjualan.pilih');
    Route::get('/penjualan/{organisasi}', [PenjualanController::class, 'index'])->whereUuid('organisasi')->name('penjualan.daftar');
    Route::get('/penjualan/{organisasi}/{penjualan}', [PenjualanController::class, 'tampil'])->whereUuid(['organisasi', 'penjualan'])->name('penjualan.tampil');
    Route::post('/penjualan/{organisasi}/{penjualan}/retur', [PenjualanController::class, 'simpanRetur'])->whereUuid(['organisasi', 'penjualan'])->name('penjualan.retur');
    Route::post('/penjualan/{organisasi}/{penjualan}/batal', [PenjualanController::class, 'batal'])->whereUuid(['organisasi', 'penjualan'])->name('penjualan.batal');

    // Tutup buku tahunan dan pembagian SHU (izin keuangan.tutup_buku).
    Route::get('/tutup-buku', [TutupBukuController::class, 'pilih'])->name('tutup-buku.pilih');
    Route::get('/tutup-buku/{organisasi}', [TutupBukuController::class, 'index'])->whereUuid('organisasi')->name('tutup-buku.daftar');
    Route::post('/tutup-buku/{organisasi}', [TutupBukuController::class, 'tutup'])->whereUuid('organisasi')->name('tutup-buku.tutup');
    Route::get('/tutup-buku/{organisasi}/{tahun}', [TutupBukuController::class, 'tampil'])->whereUuid('organisasi')->whereNumber('tahun')->name('tutup-buku.tampil');
});
