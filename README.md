![Kasir unit KOPDES POS dengan nota belanja](docs/gambar/06-kasir-unit.png)

# KOPDES POS

[![Tests](https://github.com/bomoioi-hub/kopdes/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/bomoioi-hub/kopdes/actions/workflows/tests.yml)

KOPDES POS adalah aplikasi untuk membantu koperasi desa dan kelurahan di Indonesia mengelola kegiatan hariannya. Aplikasi ini mencakup kasir (point of sale), stok barang, pembelian, distribusi barang ke unit, data anggota, simpanan, dan pembukuan keuangan. Data dari setiap unit juga bisa dikumpulkan secara berjenjang sampai ke tingkat provinsi dan nasional, sehingga pemerintah dan pengurus koperasi bisa melihat gambaran besar tanpa harus meminta laporan satu per satu.

Aplikasi dibangun dengan Laravel 13 dan PHP 8.3 ke atas, memakai MariaDB untuk database nasional dan regional, SQLite untuk database lokal di komputer kasir unit, dan Bootstrap 5 untuk tampilan.

## Demo daring

Demo dengan data karangan berjalan di https://koperasi.infinityfree.io. Nama pengguna berupa alamat email: `nasional@kopdes.demo` (admin nasional), `sumut@kopdes.demo` (admin regional Sumatera Utara), `induk@kopdes.demo` dan `induk2@kopdes.demo` (pengurus koperasi induk), serta `kasir@kopdes.demo` dan `kasir2@kopdes.demo` (kasir unit). Kata sandinya tidak dicantumkan di repo karena ditetapkan oleh pemilik situs; mintalah kepada pengelola demo. Demo ini berjalan di hosting gratis tanpa cron dan tanpa perintah `artisan`, sehingga cadangan harian, sinkronisasi terjadwal, paket flashdisk, dan penerbitan kunci manajer tidak aktif di sana. Cara pemasangannya dijelaskan di [docs/DEPLOY-INFINITYFREE.md](docs/DEPLOY-INFINITYFREE.md).

## Siapa yang memakai aplikasi ini

Aplikasi ini dibagi menjadi empat lapisan. Lapisan pertama adalah pusat nasional, yang mengatur aturan main aplikasi dan melihat ringkasan seluruh provinsi. Lapisan kedua adalah regional (provinsi), yang mengurus koperasi-koperasi di wilayahnya saja. Lapisan ketiga adalah koperasi induk, yaitu badan usaha koperasi yang membawahi beberapa unit, mengurus gudang utama, pembelian, dan keuangan. Lapisan keempat adalah unit di desa atau kelurahan, tempat kasir melayani pembeli dan petugas mencatat stok sehari-hari.

Setiap orang hanya melihat menu dan data sesuai perannya. Kasir di sebuah unit, misalnya, tidak bisa melihat data unit lain, dan admin regional tidak bisa membuka data provinsi lain.

## Tampilan aplikasi

Tangkapan layar berikut dibuat dari database demo dengan data karangan, bukan data koperasi sungguhan. Data demo berisi dua koperasi induk di Kabupaten Deli Serdang, Sumatera Utara, masing-masing dengan satu unit desa, lima jenis barang kebutuhan pokok, sekitar 150 transaksi penjualan selama dua minggu, dan dua belas anggota beserta simpanannya. Semua angka dicatat lewat layanan aplikasi yang sebenarnya (pembelian, penerimaan barang, surat jalan ke unit, penjualan, dan setoran simpanan), sehingga laporan yang tampil adalah hasil perhitungan aplikasi itu sendiri.

Tampilannya mengambil suasana buku kas koperasi: permukaan netral hangat, satu warna aksen hijau tua, dan angka rupiah dalam huruf mono tabular supaya digit setiap baris sejajar. Menu ada di bilah samping dan dikelompokkan menurut alur kerja (Laporan, Toko, Barang, Koperasi). Di kepala setiap halaman tampil jejak tingkat organisasi pengguna, misalnya Sumatera Utara › Kopdes Maju Bersama › Unit Sei Rotan, supaya pengguna selalu tahu di tingkat mana ia bekerja. Huruf Source Sans 3 dan IBM Plex Mono (lisensi OFL) serta ikon Lucide (lisensi ISC) disimpan di dalam aplikasi, jadi tampilan tetap utuh di hosting yang membatasi akses ke luar.

### Halaman masuk

![Halaman masuk](docs/gambar/01-halaman-masuk.png)

Semua pengguna masuk lewat halaman yang sama dengan email dan kata sandi. Percobaan masuk dibatasi lima kali per menit untuk menghambat tebakan kata sandi, dan setiap akun juga punya batas percobaan sendiri. Akun dan peran dikelola di database nasional, sehingga pencabutan akses cukup dilakukan di satu tempat.

### Beranda sesuai peran

![Beranda admin nasional](docs/gambar/02-beranda.png)

Setelah masuk, pengguna diarahkan ke beranda yang hanya menampilkan menu yang boleh dibuka oleh perannya, dikelompokkan bersama keterangan singkat tiap menu. Admin nasional mendapat Laporan Nasional, admin regional mendapat Laporan Regional untuk provinsinya, pengurus koperasi induk mendapat Laporan Keuangan, Produk & Harga, Pengadaan, Distribusi, Penjualan & Retur, Jatah Stok, serta Tutup Buku & SHU, dan admin unit mendapat Kasir Unit, Anggota & Simpanan, Distribusi, Penjualan & Retur, Stok Opname, serta Jatah Stok. Menu hanya memudahkan navigasi. Pemeriksaan izin yang sebenarnya tetap dilakukan oleh setiap halaman dan layanan, sehingga menebak alamat halaman tidak akan membuka data di luar wewenang.

### Laporan nasional

![Laporan nasional](docs/gambar/03-laporan-nasional.png)

Laporan nasional menjumlahkan angka dari setiap provinsi yang database regionalnya aktif: jumlah koperasi, unit, anggota aktif, penjualan bersih, dan total simpanan. Laporan ini hanya berisi angka agregat, tanpa nama anggota atau rincian transaksi. Provinsi yang database regionalnya tidak bisa dihubungi, seperti Riau pada contoh di atas, ditandai dengan jelas dan tidak membuat seluruh laporan gagal. Laporan bisa diunduh sebagai CSV.

### Laporan regional

![Laporan regional Sumatera Utara](docs/gambar/04-laporan-regional.png)

Admin regional melihat rincian per koperasi di provinsinya saja. Dari halaman ini admin juga bisa membuka peta persebaran koperasi dan mengunduh laporan dalam bentuk CSV. Admin regional Sumatera Utara tidak bisa membuka laporan provinsi lain maupun laporan nasional.

### Laporan keuangan koperasi induk

![Laporan keuangan Kopdes Maju Bersama](docs/gambar/05-laporan-keuangan.png)

Pengurus koperasi induk melihat neraca dan laba rugi koperasinya. Pembukuan memakai akuntansi berpasangan ganda (double entry): setiap pembelian, penjualan, retur, dan setoran simpanan otomatis membuat jurnal, sehingga neraca selalu seimbang. Pada contoh di atas, kas dan persediaan berasal dari pembelian barang dan penjualan di unit, simpanan pokok dan wajib anggota tercatat sebagai modal, dan laba tahun berjalan dihitung dari pendapatan penjualan dikurangi harga pokok penjualan.

### Kasir unit

![Kasir unit](docs/gambar/06-kasir-unit.png)

Kasir di unit desa mencatat penjualan di komputer lokal unit, sehingga tetap bisa berjualan ketika internet mati. Jumlah yang bisa dijual dibatasi oleh sisa jatah yang ditetapkan koperasi induk. Diskon hanya boleh diberikan oleh manajer unit, paling banyak 50 persen dari subtotal, dengan alasan yang wajib diisi dan tercatat di log. Pembayaran bisa tunai, transfer, atau QRIS. Di sisi kanan, nota belanja menghitung subtotal, diskon, total, dan kembalian selagi kasir mengisi jumlah barang. Nota itu hanya pratinjau; total yang sah tetap dihitung server saat penjualan dicatat. Tombol Perbarui data dari pusat mengambil daftar barang, harga, dan jatah terbaru, sedangkan tombol Kirim penjualan tertunda mengirim transaksi offline ke database regional ketika koneksi kembali.

### Anggota dan simpanan

![Halaman anggota dengan saldo dan riwayat simpanan](docs/gambar/07-anggota-simpanan.png)

Admin unit mendaftarkan anggota baru, membuka halaman setiap anggota, dan mencatat setoran atau penarikan simpanan pokok, wajib, dan sukarela. Nomor anggota dibuat otomatis secara berurutan untuk seluruh koperasi induk. Simpanan pokok tidak bisa ditarik selama anggota masih terdaftar, penarikan tidak boleh melebihi saldo, dan setiap transaksi langsung dijurnal ke kas. Admin unit hanya bisa membuka anggota di unitnya sendiri.

### Produk dan harga

![Halaman produk dengan harga terjadwal](docs/gambar/11-produk-harga.png)

Pengurus koperasi induk mengelola daftar barang, kategori, barcode, dan harga jual. Harga baru bisa dijadwalkan untuk tanggal tertentu, seperti harga beras yang berlaku mulai 26 Desember pada contoh di atas, tetapi tidak bisa diberlakukan mundur. Harga yang ditetapkan ulang pada tanggal yang sama dianggap koreksi, dan nilai lamanya tetap tercatat di jejak audit. Unit menerima harga baru setelah memperbarui data dari pusat di layar kasir.

### Pengadaan

![Pesanan pembelian yang diterima sebagian](docs/gambar/08-pengadaan.png)

Pengurus koperasi induk mencatat pemasok, membuat pesanan pembelian dari daftar barang, lalu mencatat penerimaan barang ke gudang induk lengkap dengan kode batch dan tanggal kedaluwarsa. Penerimaan boleh sebagian, seperti pada contoh di atas, dan tidak boleh melebihi sisa pesanan. Barang yang diterima menambah stok gudang induk dan utang ke pemasok. Pesanan yang belum menerima barang apa pun masih bisa dibatalkan.

### Distribusi ke unit

![Pembuatan surat jalan dari gudang induk](docs/gambar/09-distribusi.png)

Pengurus koperasi induk mengirim barang ke unit dengan surat jalan. Layar ini menampilkan stok setiap gudang induk, dan pengiriman ditolak jika stok tidak cukup. Barang diambil dari batch yang paling cepat kedaluwarsa lebih dulu. Di sisi unit, admin unit melihat surat jalan yang ditujukan ke unitnya, memeriksa barang yang datang, lalu mencatat penerimaan. Stok unit baru bertambah setelah penerimaan dicatat, dan satu surat jalan tidak bisa diterima dua kali.

### Penjualan dan retur

![Penjualan yang diretur sebagian](docs/gambar/14-retur-penjualan.png)

Admin unit melihat penjualan unitnya per rentang tanggal dan mencatat retur sebagian dengan alasan yang wajib diisi. Barang yang diretur kembali ke stok gudang unit, dan uang yang dikembalikan dihitung sebanding dengan harga setelah diskon dan pajak. Pengurus koperasi induk melihat penjualan seluruh unit dan bisa membatalkan sisa transaksi. Kasir tidak bisa membatalkan penjualannya sendiri, dan penjualan tidak pernah dihapus.

### Jatah stok unit

![Jatah stok per unit dan keputusan pengajuan](docs/gambar/12-jatah-stok.png)

Jatah berjalan adalah jumlah barang yang boleh dijual unit saat offline. Pengurus koperasi induk menetapkan batas tertinggi jatah setiap unit per barang. Unit mengajukan kenaikan jatah sampai batas itu, dan kenaikan baru berlaku setelah disetujui koperasi induk dari layar yang sama.

### Stok opname

![Hasil stok opname dengan selisih](docs/gambar/13-stok-opname.png)

Admin unit menghitung fisik barang di gudangnya. Setelah opname dimulai, saldo sistem setiap barang dan batch dicatat. Hitungan boleh disimpan berkali-kali selama opname belum selesai. Saat diselesaikan, selisih terhadap saldo terkini dicatat sebagai koreksi stok, sehingga penjualan yang terjadi selama penghitungan tidak tertimpa.

### Tutup buku dan SHU

![Layar tutup buku dan pembagian SHU](docs/gambar/10-tutup-buku.png)

Pengurus koperasi induk menutup buku setiap tahun dari layar ini. Hanya tahun yang sudah berakhir dan belum ditutup yang ditawarkan, lengkap dengan laba bersih sementaranya, dan penutupan wajib dikonfirmasi karena tidak dapat dibatalkan. Setelah ditutup, laba dibagi sebagai SHU menurut persentase yang tampil di sebelah kanan, dan rincian bagian jasa setiap anggota bisa dibuka. Persentase itu masih contoh dan harus disesuaikan dengan AD/ART koperasi sebelum dipakai.

## Prinsip dasar

Aplikasi ini menganut satu prinsip yang mudah diingat: satu platform nasional, database regional yang terpisah, operasional koperasi yang tersebar, dan sinkronisasi yang terintegrasi. Artinya, setiap provinsi menyimpan datanya sendiri, setiap unit bekerja secara mandiri, dan semuanya tetap bisa dikonsolidasikan ketika terhubung.

## Bagaimana kalau internet mati

Kasir tetap bisa berjualan walaupun internet terputus. Transaksi disimpan di komputer lokal unit tersebut dan diberi nomor unik, lalu dikirim ke server ketika koneksi kembali. Transaksi di komputer lokal tidak akan dihapus sebelum server benar-benar mengonfirmasi bahwa data sudah diterima. Selama internet mati, angka yang tampil di dashboard nasional tidak dianggap final, dan akan ditandai sebagai belum terkonsolidasi.

Jika tidak ada internet sama sekali tetapi ada kebutuhan memindahkan data, aplikasi menyediakan jalur melalui flashdisk. Data dikemas, dienkripsi, dan diberi tanda tangan digital, sehingga file yang diubah di tengah jalan akan ditolak oleh penerima.

## Keputusan yang sudah disepakati

Data akun pengguna dikelola secara terpusat di tingkat nasional, sehingga hanya ada satu sumber kebenaran untuk siapa yang boleh masuk dan dengan peran apa. Regional hanya menyimpan salinan yang diperlukan untuk bekerja.

Jatah stok setiap unit ditetapkan oleh koperasi induknya. Ketika sebuah unit sedang offline, unit hanya boleh menjual sampai batas jatahnya, sehingga dua unit tidak bisa menjual barang yang sama secara bersamaan.

Keputusan lain beserta alasannya tercatat di DECISIONS.md.

## Menjalankan di komputer sendiri

Aplikasi membutuhkan PHP 8.3 atau lebih baru dengan ekstensi pdo_mysql, pdo_sqlite, sodium, dan mbstring, Composer, serta MariaDB 10.11 (misalnya dari XAMPP). Langkah build Node tidak diperlukan karena tampilan memakai Bootstrap dari CDN.

Pasang dependensi, salin berkas lingkungan, dan buat kunci aplikasi:

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Zona waktu aplikasi diatur dengan `APP_TIMEZONE` dan bawaannya WIB (`Asia/Jakarta`) untuk semua provinsi, sehingga waktu transaksi dan batas tahun buku seragam.

Buat database `kopdes_sistem` dan `kopdes_national` di MariaDB, lalu isi kredensialnya di `.env` pada variabel `DB_*` dan `KOPDES_NATIONAL_DB_*`. Setelah itu jalankan migrasi, impor data wilayah, buat admin nasional pertama, dan daftarkan database regional provinsi:

```bash
php artisan kopdes:migrasi
php artisan kopdes:impor-wilayah /path/berkas-wilayah.csv
php artisan kopdes:pasang-admin email@instansi.go.id "Nama Lengkap"
php artisan kopdes:daftar-regional 12 "Regional Sumatera Utara" --host=127.0.0.1 --port=3306 --database=kopdes_regional_12 --user=PENGGUNA
php artisan serve
```

Aplikasi lalu bisa dibuka di `http://127.0.0.1:8000`. Untuk komputer kasir unit, jalankan `php artisan kopdes:migrasi --lokal` dan isi `KOPDES_UNIT_ORGANIZATION_ID` di `.env` dengan ID unit tersebut. Pemasangan di hosting dijelaskan lengkap di docs/DEPLOY.md.

## Menjalankan tes

Tes otomatis berjalan di MariaDB dan, demi keamanan, hanya mau berjalan di database yang namanya berakhiran `_test`, sehingga database pengembangan atau produksi tidak mungkin terhapus. Siapkan dua database uji, lalu jalankan tes:

```bash
mysql -u root -e "CREATE DATABASE kopdes_national_test; CREATE DATABASE kopdes_regional_test;"
php artisan test
```

Nama database nasional uji sudah diatur di `phpunit.xml`, sedangkan nama pengguna dan kata sandinya diambil dari `KOPDES_NATIONAL_DB_USERNAME` dan `KOPDES_NATIONAL_DB_PASSWORD` di `.env`. Pengguna tersebut perlu hak penuh pada kedua database uji. Tes cadangan juga memerlukan program `mariadb-dump`.

Setiap push ke `main` dan `develop` serta setiap pull request menjalankan seluruh tes di GitHub Actions pada PHP 8.3, 8.4, dan 8.5 dengan MariaDB 10.11. Saat ini ada 364 tes dengan 1.616 asersi, termasuk skenario wajib seperti paket yang sama tidak boleh diimpor dua kali dan stok yang tidak boleh menjadi negatif akibat transaksi bersamaan.

## Status pengerjaan

Fitur dari tahap pertama sampai kesembilan di ROADMAP.md sudah dibangun di branch `develop`, tetapi uji beban, uji oleh pengguna, dan peluncuran resmi belum dilakukan. Aplikasi sudah mencakup kasir offline dan sinkronisasi, transfer paket dengan enkripsi, pengelolaan kunci manajer, API baca, diskon dan PPN, pembayaran non-tunai, rekonsiliasi, produk dan harga, pengadaan dan distribusi, jatah stok, stok opname, retur penjualan, keanggotaan dan simpanan, akuntansi, tutup buku dan SHU, peta persebaran, ekspor CSV, jejak audit, dan cadangan harian.

Untuk pemasangan di hosting, ikuti docs/DEPLOY.md, atau docs/DEPLOY-INFINITYFREE.md untuk hosting gratis tanpa SSH seperti InfinityFree. Prosedur cadangan dan pemulihan ada di docs/PEMULIHAN.md, catatan keamanan ada di AUDIT_KEAMANAN.md, rancangan database ada di DATABASE.md, dan panduan untuk setiap peran admin ada di PANDUAN_PENGGUNA.md.

## Catatan

Dokumen master yang menjadi dasar proyek ini memuat banyak ketentuan, termasuk aturan SHU, pelindungan data anggota, dan integrasi QRIS. Ketentuan-ketentuan tersebut perlu diverifikasi lagi ke sumber resmi sebelum diterapkan dalam kode.
