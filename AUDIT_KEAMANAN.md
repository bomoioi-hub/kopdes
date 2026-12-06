# Audit Keamanan KOPDES POS (tahap awal)

Dokumen ini mencatat apa yang sudah diperiksa dari kode, apa yang sudah diperbaiki, dan apa yang belum bisa diperiksa tanpa server sungguhan.

## Yang diperiksa

Pemeriksaan dilakukan terhadap kode di repo, bukan terhadap server yang sudah berjalan. Ada tiga bagian. Pertama, pola kode yang berbahaya: kueri SQL mentah, keluaran Blade yang tidak di-escape, dan penggunaan enkripsi. Kedua, alur login dan sesi. Ketiga, kerentanan yang sudah diketahui pada dependensi Composer, dengan perintah `composer audit`, yang hasilnya tidak menemukan advisori.

Hasil pemeriksaan pola kode: tidak ada keluaran Blade tanpa escape. Satu-satunya `DB::raw` ada di laporan tutup buku, dan isinya konstanta tetap, bukan input pengguna. Kredensial database regional didekripsi dengan `Crypt` dari Laravel, memakai `APP_KEY`.

## Temuan dan perbaikan

**Login tidak dibatasi percobaannya.** Sebelumnya siapa pun bisa mencoba kata sandi tanpa batas. Sekarang percobaan login dibatasi 5 kali per menit per alamat, dan percobaan berikutnya mendapat respons 429.

**Akun nonaktif atau diblokir masih bisa login.** Kata sandi yang benar sudah cukup untuk masuk, walaupun status akun bukan aktif. Sekarang akun yang statusnya bukan aktif langsung dikeluarkan dan diberi pesan yang sama dengan kegagalan biasa. Pesan itu tidak membocorkan apakah kata sandinya benar.

**`APP_DEBUG` bernilai true di contoh konfigurasi.** Mode debug menampilkan jejak kode dan kadang kredensial ke pengguna. Contoh konfigurasi sekarang memakai `false`. Pengembang lokal boleh mengubahnya ke `true` di berkas `.env` masing-masing.

**Sesi tidak dienkripsi.** Sekarang `SESSION_ENCRYPT` bernilai `true` di contoh konfigurasi.

**Perlindungan mass-assignment sudah benar.** Kolom `status` pada model pengguna tidak bisa diisi lewat input massal. Ini sengaja dibiarkan, supaya status hanya bisa diubah lewat layanan yang punya izin.

## Ditambahkan pada tahap 9

Pembatasan login sekarang juga dipasang per akun. Setelah 10 kegagalan dalam 15 menit untuk satu email, akun itu ditahan sementara dari alamat IP mana pun, sehingga serangan dari banyak alamat tidak lagi lolos. Pembatasan per alamat tetap berlaku.

Tindakan sensitif sekarang tercatat di tabel audit_log: pemberian peran, penerbitan dan pencabutan token API, pencabutan kunci manajer, dan tutup buku. Tabel ini hanya ditambah dan tidak pernah diubah atau dihapus oleh aplikasi. Rincian yang dicatat hanya identitas dan angka, tidak pernah kata sandi, kunci privat, atau token asli. Catatan token dan kunci yang dicabut dari terminal belum mencantumkan pelaku, karena perintah pencabutannya belum meneruskan identitas admin.

Kebijakan kata sandi minimal 12 karakter, memuat huruf dan angka, dan tidak memuat bagian dari email. Kebijakan ini ditegakkan lewat perintah kopdes:atur-sandi di server, karena belum ada alur pengaturan kata sandi di antarmuka. Login tidak memeriksa kebijakan ini, sehingga akun lama tetap bisa masuk sampai kata sandinya diganti.

## Yang belum diperiksa, dan perlu server

Uji penetrasi terhadap server yang berjalan belum dilakukan. Konfigurasi TLS, header keamanan, dan perilaku di balik proxy hanya bisa dinilai di server sungguhan.

Tidak ada autentikasi dua faktor. Untuk peran yang bisa membuka laporan keuangan dan menutup buku, ini sebaiknya dipertimbangkan.

Penghapusan izin belum tercatat di audit_log, karena belum ada jalur penghapusan izin yang terpisah dari pemberian peran.

Kebijakan kata sandi belum ditegakkan untuk akun yang sudah ada sebelum perintah ini dipakai. Alur ganti kata sandi di antarmuka juga belum dibangun.

Rotasi `APP_KEY` belum diatur. Jika kunci berubah, kredensial regional yang sudah terenkripsi tidak bisa didekripsi lagi.

Keamanan node lokal offline dan transfer flashdisk belum dibangun, jadi belum bisa diaudit.

## Cara menjalankan ulang

Jalankan `composer audit` dan `php artisan test`. Pemeriksaan keamanan yang tercakup dalam tes ada di `tests/Feature/KeamananLoginTest.php`.
