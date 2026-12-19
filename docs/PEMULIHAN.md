# Cadangan dan pemulihan KOPDES POS

Dokumen ini menjelaskan cara membuat, memeriksa, dan memulihkan cadangan. Pemulihan sengaja dikerjakan langkah demi langkah oleh admin, bukan lewat satu perintah, supaya database produksi tidak tertimpa karena kesalahan ketik.

## Membuat cadangan

Cadangan dibuat setiap hari pukul 01.30 oleh jadwal `kopdes:cadangan`. Perintah ini juga bisa dijalankan manual dengan `php artisan kopdes:cadangan`. Lokasi penyimpanan diatur lewat `KOPDES_CADANGAN_FOLDER`, dan lama simpan lewat `KOPDES_CADANGAN_SIMPAN_HARI` (default 14 hari). Setiap cadangan berisi dump database nasional, dump setiap database regional yang statusnya tidak nonaktif, dan salinan database lokal SQLite, masing-masing dengan SHA-256 di `manifest.json`. Jika satu dump gagal, seluruh folder cadangan itu dihapus, sehingga folder yang ada selalu berarti cadangan yang lengkap.

Kredensial database tidak pernah ditulis ke cadangan dan tidak muncul sebagai argumen perintah. Pastikan folder cadangan hanya bisa dibaca admin server, karena dump tetap memuat seluruh data koperasi.

## Memeriksa cadangan

Sebelum memulihkan apa pun, periksa dulu keutuhannya:

```
php artisan kopdes:verifikasi-cadangan /path/ke/folder/20261206-013000
```

Perintah ini membandingkan setiap berkas dengan manifest. Jika ada berkas yang berubah atau hilang, jangan dipulihkan. Pakai cadangan sebelumnya.

## Memulihkan

Lakukan di jendela pemeliharaan, dengan aplikasi dihentikan dari akses pengguna.

1. Aktifkan mode pemeliharaan dengan `php artisan down`, lalu hentikan penjadwal dan antrean.
2. Jalankan pemeriksaan keutuhan seperti di atas.
3. Untuk setiap berkas `.sql.gz`, buat ulang database tujuannya kosong, lalu impor dump-nya. Contoh untuk database nasional: `gunzip -c kopdes_national.sql.gz | mariadb -u USER -p kopdes_national`. Ulangi untuk setiap database regional, dengan nama database yang sesuai di registri.
4. Salin `kopdes_local.sqlite` kembali ke lokasi database lokal node tersebut.
5. Jalankan `php artisan migrate:status` untuk memastikan semua migrasi tercatat sebagai sudah berjalan.
6. Jalankan `php artisan kopdes:rekonsiliasi <id-organisasi-unit>` pada setiap node unit. Hasil yang bersih menunjukkan penjualan lokal dan pusat sudah sejalan. Penjualan yang muncul sebagai belum terkirim akan terkirim otomatis oleh sinkronisasi berikutnya.
7. Jalankan `php artisan up` dan pantau log selama satu jam pertama.

## Catatan

Cadangan dari sebelum penerbitan atau pencabutan kunci tidak memuat perubahan sesudahnya. Setelah pemulihan, periksa daftar kunci aktif dengan `php artisan kopdes:kunci-jatuh-tempo` dan bandingkan dengan catatan bukti penyerahan, karena perubahan kunci sesudah cadangan bisa hilang.

Uji pemulihan dilakukan di server staging sebelum peluncuran. Cadangan yang belum pernah dipulihkan di tempat lain belum bisa dianggap berfungsi.
