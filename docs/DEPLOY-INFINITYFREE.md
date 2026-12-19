# Demo KOPDES POS di InfinityFree

Panduan ini menjelaskan cara demo KOPDES POS dipasang di hosting gratis InfinityFree, seperti yang berjalan di https://koperasi.infinityfree.io. Untuk pemasangan produksi di hosting yang menyediakan SSH dan cron, ikuti [DEPLOY.md](DEPLOY.md).

Data di demo itu karangan, bukan data koperasi sungguhan. Isinya dua koperasi induk di Kabupaten Deli Serdang, Sumatera Utara, masing-masing dengan satu unit desa.

## Mengapa perlu cara khusus

InfinityFree tidak menyediakan SSH, perintah `artisan`, cron, maupun fungsi `exec`. Akar domainnya juga langsung folder `htdocs`, bukan folder `public`. Berkas ZIP yang diunggah lewat FTP dihapus, berkas di atas 10 MB dihapus, berkas PHP atau JavaScript di atas 1 MB ditolak, dan jumlah berkas dibatasi kuota inode (80.000 di akun gratis).

Karena itu aplikasi diunggah sudah lengkap dengan `vendor/`, dan semua pekerjaan yang biasanya memakai `artisan` dilakukan dengan dua cara: dibangun lebih dulu di komputer sendiri, atau dikerjakan oleh halaman pemasang sekali pakai di server.

## Isi folder deploy/infinityfree

- `bangun-paket.sh` membangun paket unggah dari branch `main`. Langkahnya: `composer install --no-dev`, merampingkan `vendor/` menjadi sekitar 6.600 berkas, membuat `APP_KEY` baru, menyiapkan database kasir lokal SQLite, lalu menyalin halaman pemasang dengan nama acak.
- `env.contoh` adalah contoh `.env` produksi untuk InfinityFree.
- `index.php` dan `htaccess.txt` menjadikan `htdocs` sebagai akar aplikasi. Aset di `css/`, `fonts/`, `favicon.ico`, dan `robots.txt` dilayani dari `public/`, sedangkan semua permintaan lain diteruskan ke `index.php`. Dengan begitu `.env`, `vendor/`, dan `storage/` tidak pernah bisa diunduh.
- `pasang.php` adalah halaman pemasang sekali pakai.

## Langkah pemasangan

1. **Buat database.** Di panel InfinityFree, buka MySQL Databases dan buat dua database: satu untuk database nasional (misalnya `<akun>_kopdesnas`) dan satu untuk database regional Sumatera Utara (misalnya `<akun>_kopdessumut`). Catat host MySQL-nya, misalnya `sqlXXX.infinityfree.com`.

2. **Siapkan `.env`.** Salin `deploy/infinityfree/env.contoh`, lalu isi domain, host MySQL, nama akun, nama kedua database, dan jalur absolut `htdocs` di server. Biarkan `DB_PASSWORD` dan `KOPDES_NATIONAL_DB_PASSWORD` kosong.

3. **Bangun paket.** Jalankan perintah berikut dari folder repo:

   ```
   deploy/infinityfree/bangun-paket.sh ../paket berkas.env [nasional.sql.gz regional.sql.gz]
   ```

   Dua dump terakhir bersifat opsional. Itu adalah dump data demo dari database lokal, yang akan diimpor oleh halaman pemasang. Dump tidak disimpan di repo. Bila dibuat sendiri, kosongkan dulu kata sandi akun di dalamnya, supaya akun demo hanya bisa dipakai setelah kata sandinya ditetapkan di server.

4. **Unggah ke server.** Di FileZilla, aktifkan Server → Force showing hidden files, supaya `.htaccess` dan `.env` ikut terunggah. Unggah isi folder `paket/htdocs`, bukan foldernya, ke `/<domain>/htdocs`. Menaikkan Transfers → Maximum simultaneous transfers dari 4 menjadi 8 mempercepat unggahan. Sambungan InfinityFree sering putus, jadi antrekan ulang transfer yang gagal sampai tab Failed transfers kosong.

5. **Jalankan halaman pemasang.** Buka halaman pemasang yang namanya dicetak di akhir langkah 3.
   - Periksa diagnosa server di bagian atas halaman. Versi PHP, ekstensi, deteksi HTTPS, dan izin tulis harus lulus.
   - Pada langkah 1, tempel MySQL Password dari panel. Halaman ini menyimpannya ke `.env`, mengimpor data demo bila kotak impor dicentang, dan mendaftarkan kredensial database regional dengan enkripsi `APP_KEY`.
   - Pada langkah 2, tetapkan kata sandi untuk akun yang ingin dipakai. Aturannya minimal 12 karakter, ada huruf dan angka, dan tidak memuat bagian dari email.
   - Terakhir, tekan "Selesai dan hapus pemasang". Halaman ini menghapus dirinya sendiri beserta dump di `storage/app/pasang/`.

## Akun demo

Nama pengguna adalah alamat email:

| Email | Peran |
|---|---|
| `nasional@kopdes.demo` | Admin nasional |
| `sumut@kopdes.demo` | Admin regional Sumatera Utara |
| `induk@kopdes.demo` | Pengurus koperasi induk pertama (Kopdes Maju Bersama) |
| `kasir@kopdes.demo` | Kasir Unit Sei Rotan milik koperasi pertama |
| `induk2@kopdes.demo` | Pengurus koperasi induk kedua |
| `kasir2@kopdes.demo` | Kasir unit milik koperasi kedua |

Kata sandinya tidak dicantumkan di repo. Pemilik situs menetapkannya sendiri di halaman pemasang, dan akun yang tidak diberi kata sandi tetap tidak bisa dipakai masuk.

## Memperbarui demo

Untuk perubahan kode, cukup unggah ulang berkas yang berubah ke lokasi yang sama di `htdocs`. Contohnya `public/css/kopdes.css`, view di `resources/views`, atau kelas di `app/`. Laravel mengompilasi ulang view secara otomatis. Jangan menimpa `.env`, karena berkas itu menyimpan `APP_KEY` dan kata sandi MySQL. Bila `APP_KEY` diganti, kredensial database regional tidak bisa dibuka lagi.

Bila menambah aturan baru di `.htaccess`, unggah juga `.htaccess` hasil `htaccess.txt`. Aturan pengecualian halaman pemasang di dalamnya tidak berbahaya walaupun halaman itu sudah dihapus.

## Batasan di InfinityFree

Fitur yang memerlukan cron atau `artisan` tidak berjalan di hosting ini. Itu mencakup cadangan harian, sinkronisasi otomatis terjadwal, paket flashdisk, dan penerbitan kunci manajer.

Layar Kasir Unit memakai satu berkas SQLite bersama di `storage/app/kopdes_local.sqlite` sebagai simulasi komputer unit, jadi cobalah satu kasir saja dalam satu waktu. Tekan "Perbarui data dari pusat" sebelum berjualan, dan "Kirim penjualan tertunda" untuk mengirim penjualan ke database regional.

Layar lain berjalan penuh: laporan, anggota dan simpanan, produk dan harga, pengadaan, distribusi, penjualan dan retur, jatah stok, stok opname, serta tutup buku. Database regional Riau sengaja didaftarkan tanpa kredensial, untuk menunjukkan penanda provinsi yang tidak terhubung di laporan nasional.

## Bila ada masalah

- **Semua alamat menampilkan 404.** Berarti `.htaccess` belum terunggah. Aktifkan Force showing hidden files, lalu unggah ulang.
- **Galat 500 di halaman masuk.** Biasanya aplikasi tidak bisa tersambung ke MySQL. Penyebab yang sering terjadi adalah kata sandi akun hosting diganti. Di InfinityFree, kata sandi FTP dan MySQL sama dengan kata sandi akun, jadi `DB_PASSWORD`, `KOPDES_NATIONAL_DB_PASSWORD`, dan kredensial regional ikut tidak berlaku. Perbarui ketiganya, misalnya dengan mengunggah ulang halaman pemasang sementara dan menjalankan langkah 1 tanpa impor.
- **Masuk selalu kembali ke halaman masuk.** Pastikan situs dibuka lewat `https://`, karena cookie sesi dikirim dengan atribut Secure.
- **Tombol "Selesai" tidak bereaksi.** Tombol itu meminta konfirmasi lewat kotak dialog browser. Pastikan dialog konfirmasi tidak diblokir.
