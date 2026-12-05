# Rencana API untuk Aplikasi Terhubung

Dokumen ini menjelaskan cara aplikasi lain terhubung dengan KOPDES POS. Rencana ini belum dibangun dan bisa diubah sebelum pengerjaan dimulai.

## Tujuan dan batasan

Aplikasi terpisah berbicara dengan KOPDES lewat API, bukan lewat akses langsung ke database. Alasannya, aturan izin peran (RBAC) dan daftar koneksi regional hanya berlaku di dalam aplikasi KOPDES. Jika aplikasi lain membaca tabel langsung, aturan tersebut terlewati dan jejak akses tidak tercatat. Dengan API, setiap permintaan tetap diperiksa oleh AccessChecker seperti permintaan dari layar web.

API tidak boleh mencakup operasi yang menyentuh kunci privat. Penerbitan, penggantian, dan penyerahan kunci tetap dilakukan lewat perangkat fisik sesuai keputusan yang sudah dicatat di DECISIONS.md. Pencabutan kunci tetap lewat layar web yang sudah dibuat di PR 36, dan tidak ikut masuk API pada tahap ini.

## Autentikasi dan token

Setiap aplikasi terhubung memiliki akun sendiri di database nasional dengan peran khusus aplikasi. Admin nasional menerbitkan token untuk akun itu. Token ditampilkan sekali saat dibuat, lalu hanya disimpan dalam bentuk hash, sehingga kebocoran isi database tidak langsung membocorkan token. Setiap token berlaku 30 hari, lalu harus diperpanjang, dan dapat dicabut kapan pun tanpa mengganggu token lain.

Permintaan membawa token di header Authorization. Token hanya berlaku untuk organisasi yang diberikan kepadanya. Dengan cara ini, aplikasi yang hanya terhubung dengan satu unit tidak bisa membaca data koperasi lain, walaupun tokennya valid. Pemeriksaan ini memakai AccessChecker yang sama, bukan aturan baru.

Paket token Laravel yang akan dipakai perlu dicek dulu kompatibilitasnya dengan Laravel 13 sebelum dipasang.

## Tahap 1: API baca

Tahap pertama hanya membaca data, di bawah awalan /api/v1. Endpoint awalnya mencakup daftar koperasi dan unit yang boleh dilihat token, saldo stok per produk untuk satu unit, dan ringkasan penjualan per periode. Semua respons berbentuk JSON dengan kode galat yang konsisten. Token tanpa izin menerima 403, token yang tidak dikenali atau sudah dicabut menerima 401, dan permintaan yang tidak valid menerima 422.

Pembatasan jumlah permintaan per token perlu ditetapkan. Usulan awal adalah 60 permintaan per menit per token, dan angka ini bisa dinaikkan jika aplikasi terhubung memerlukannya.

## Tahap 2: API tulis terbatas

Tahap kedua membuka penulisan terbatas, misalnya mencatat penjualan dari aplikasi lain. Setiap permintaan tulis wajib membawa kunci idempotensi, sehingga pengiriman ulang karena jaringan terputus tidak membuat data ganda. Penjualan dari aplikasi lain diperlakukan seperti penjualan offline: lewat PosSaleService dan aturan harga serta jatah yang sudah berlaku, sehingga tidak ada jalur baru yang melewati pemeriksaan.

Setiap permintaan tulis dicatat di log audit, termasuk token yang dipakai dan waktunya. Catatan ini penting karena audit log yang lengkap sudah dijadwalkan untuk versi kedua.

## Yang sengaja tidak dibuat

Operasi kunci, pembatalan penjualan, perubahan jatah stok, dan penambahan anggota tidak dibuka lewat API pada tahap mana pun di rencana ini. Operasi tersebut memerlukan pertimbangan tersendiri atau tetap berjalan di layar web dengan pengguna manusia yang bertanggung jawab.

## Pengujian

Setiap endpoint diuji dengan token yang sah, token tanpa izin, token yang sudah dicabut, dan token dari organisasi lain. Permintaan tulis juga diuji dengan kunci idempotensi yang sama dua kali untuk memastikan tidak ada data ganda.

## Keputusan awal

Pengguna aplikasi terhubung adalah pengurus pusat yang ditunjuk. Karena itu, token hanya membuka data organisasi induk tempat pengurus itu ditunjuk beserta unit-unit di bawahnya, dan tahap 1 tidak membuka layar atau data kasir. Pengurus pusat bekerja secara daring, sehingga aplikasi ini tidak memerlukan penyimpanan lokal dan tidak memakai alur sinkronisasi offline. Tahap 2 yang menulis data penjualan kemungkinan tidak diperlukan untuk pengguna ini, dan akan diputuskan ulang bila ada kebutuhan.

Masa berlaku token ditetapkan 30 hari. Setelah itu token harus diperpanjang oleh admin nasional.

Pengurus pusat yang ditunjuk adalah pegawai negeri sipil (PNS) kementerian. Penunjukan dan pergantiannya ditetapkan di luar KOPDES. Karena itu, ketika seorang pengurus diganti, token miliknya harus dicabut pada hari penggantian, dan pengganti menerima token baru. Pencabutan tidak menunggu token habis masa berlakunya.

## Pertanyaan yang masih terbuka

Apakah kementerian sudah memiliki sistem masuk tunggal (single sign-on) untuk pegawainya. Jika ada, autentikasi pengurus pusat sebaiknya memakai sistem itu, bukan akun KOPDES, dan rancangan token di atas perlu disesuaikan.

Pertama, apakah aplikasi terpisah itu akan dipakai oleh kasir di unit, oleh pengurus di pusat, atau keduanya, karena jawabannya menentukan organisasi mana yang perlu dibuka. Kedua, apakah aplikasi itu perlu bekerja saat offline, karena jika ya, ia harus menyimpan data sendiri dan memakai alur sinkronisasi yang sudah ada. Ketiga, berapa lama token sebaiknya berlaku, dan apakah perlu proses perpanjangan.
