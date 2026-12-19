# Panduan pemasangan KOPDES POS di hosting

Panduan ini ditujukan untuk admin yang memasang aplikasi di server hosting atau VPS. Aplikasi tidak memerlukan langkah build Node, karena tampilan memakai Bootstrap dari CDN. Semua perintah dijalankan dari folder aplikasi. Untuk hosting gratis tanpa SSH, cron, dan `artisan` seperti InfinityFree, ikuti [DEPLOY-INFINITYFREE.md](DEPLOY-INFINITYFREE.md).

## Kebutuhan server

Aplikasi membutuhkan PHP 8.3 atau lebih baru dengan ekstensi pdo_mysql, sodium, mbstring, openssl, ctype, json, dan fileinfo. Database yang didukung adalah MariaDB 10.11 atau MySQL 8. Server juga perlu Composer dan `mariadb-dump`, karena cadangan harian memakai alat itu. Pastikan web server mengarah ke folder `public`, dan HTTPS sudah aktif sebelum aplikasi dibuka untuk pengguna.

## Langkah pemasangan

Unggah kode ke server, lalu pasang dependensi produksi dengan `composer install --no-dev --optimize-autoloader`. Salin `.env.example` menjadi `.env`, lalu isi nilai yang sesuai: `APP_URL` dengan alamat HTTPS, kredensial database, `KOPDES_CADANGAN_FOLDER` yang berada di luar folder publik, dan `KOPDES_TRUSTED_PROXIES` jika ada reverse proxy di depan aplikasi.

Zona waktu aplikasi diatur dengan `APP_TIMEZONE`, bawaannya `Asia/Jakarta` (WIB). Zona ini dipakai untuk semua provinsi, termasuk wilayah WITA dan WIT, supaya waktu transaksi dan batas tahun buku seragam di seluruh database. Tentukan zona ini sebelum ada data dan jangan diubah sesudahnya, karena waktu yang sudah tersimpan tidak ikut dikonversi.

Buat kunci aplikasi dengan `php artisan key:generate` sekali saja. Kunci ini dipakai untuk mengenkripsi kredensial database regional, jadi jangan pernah menggantinya setelah ada data, dan simpan salinannya di tempat yang aman di luar server.

Siapkan tiga database MariaDB dengan pengguna masing-masing. Database `kopdes_sistem` dipakai framework untuk sesi, cache, dan antrean. Database `kopdes_national` berisi akun, peran, dan registri. Pengguna `kopdes_nasional` hanya perlu hak penuh pada database `kopdes_national` dan database regional yang akan dibuat, bukan hak root.

Jalankan migrasi ke semua database dengan `php artisan kopdes:migrasi`. Perintah ini juga mengisi peran dan izin dari konfigurasi.

Impor data wilayah dengan `php artisan kopdes:impor-wilayah /path/berkas-wilayah.csv`. Berkas berisi dua kolom, yaitu kode dan nama, dengan pemisah koma atau titik koma. Kode provinsi dua digit, kabupaten empat digit, kecamatan enam digit, dan desa sepuluh digit, dengan atau tanpa titik. Impor bisa diulang dengan aman.

Buat admin nasional pertama dengan `php artisan kopdes:pasang-admin email@instansi.go.id "Nama Lengkap"`. Perintah ini hanya bisa dijalankan sekali, selama belum ada admin nasional. Kata sandi diminta lewat prompt, tidak pernah sebagai argumen, dan harus memenuhi kebijakan: minimal 12 karakter, memuat huruf dan angka, dan tidak memuat bagian dari email.

Daftarkan database regional setiap provinsi dengan `php artisan kopdes:daftar-regional 12 "Regional Sumatera Utara" --host=HOST --port=3306 --database=NAMA_DB --user=PENGGUNA`. Kata sandi diminta lewat prompt. Pendaftaran dibatalkan otomatis jika koneksinya tidak bisa dibuka.

Atur jadwal server dengan satu entri cron: `* * * * * cd /path/ke/kopdes && php artisan schedule:run >> /dev/null 2>&1`. Jadwal ini menjalankan cadangan harian pukul 01.30.

Terakhir, optimalkan aplikasi dengan `php artisan config:cache`, `php artisan route:cache`, dan `php artisan view:cache`. Pastikan folder `storage` dan `bootstrap/cache` bisa ditulis oleh pengguna web server. Cek bahwa `https://alamat-anda/up` menjawab sehat.

## Komputer unit

Setiap komputer unit adalah node terpisah dengan database SQLite lokal. Di komputer unit, jalankan `php artisan kopdes:migrasi --lokal` dan atur `KOPDES_UNIT_ORGANIZATION_ID` di `.env`. Sinkronisasi otomatis berjalan lewat jadwal yang sama.

## Pembaruan

Untuk memperbarui aplikasi, aktifkan mode pemeliharaan dengan `php artisan down`, tarik kode terbaru, jalankan `composer install --no-dev --optimize-autoloader`, jalankan `php artisan kopdes:migrasi`, bersihkan cache dengan `php artisan optimize:clear` lalu cache ulang dengan `php artisan optimize`, dan akhiri dengan `php artisan up`.

## Sebelum aplikasi dibuka untuk pengguna

Pastikan cadangan pertama berhasil dibuat dengan `php artisan kopdes:cadangan` dan lolos `php artisan kopdes:verifikasi-cadangan`. Uji juga pemulihan di server staging mengikuti `docs/PEMULIHAN.md`. Cadangan yang belum pernah dipulihkan belum bisa dianggap berfungsi.

Periksa juga bahwa `APP_DEBUG` bernilai false, `SESSION_SECURE_COOKIE` bernilai true, dan port database hanya bisa diakses dari server aplikasi. Jalankan `composer audit` dan catat hasilnya. Uji beban dengan transaksi bersamaan dari beberapa perangkat sebaiknya dilakukan sebelum peluncuran, karena itu belum bisa dibuktikan dari lingkungan pengembangan.
