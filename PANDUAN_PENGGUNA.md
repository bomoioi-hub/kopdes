# Panduan Penggunaan KOPDES POS untuk Setiap Admin

Panduan ini menjelaskan apa yang boleh dan tidak boleh dilakukan oleh setiap jenis admin. Ada empat peran: admin nasional, admin regional, admin koperasi induk, dan admin unit. Setiap peran hanya bisa melihat dan mengubah data sesuai wilayah dan lingkupnya. Aturan ini diterapkan oleh sistem, bukan hanya oleh kebijakan tertulis, sehingga admin tidak bisa melampaui batasnya walaupun ingin.

Sebelum membaca bagian peran masing-masing, perlu dipahami satu hal. Sebagian besar fitur di KOPDES POS dijalankan sebagai layanan di belakang layar dan lewat perintah di server. Antarmuka web yang sudah tersedia adalah beranda sesuai peran, laporan nasional, laporan regional beserta peta persebaran dan ekspor CSV, laporan keuangan, kasir unit, anggota dan simpanan, produk dan harga, pengadaan, distribusi dan penerimaan barang, penjualan dan retur, jatah stok, stok opname, tutup buku dan SHU, layar kunci manajer, dan daftar impor paket. Bagian berikut menjelaskan apa yang dirancang untuk dilakukan setiap peran, termasuk fitur yang belum punya layar sendiri.

## Tampilan layar yang sudah ada

Tangkapan layar berikut dibuat dari database demo dengan akun dan data contoh, bukan data koperasi sungguhan. Penjelasan setiap layar ada di README.md.

![Halaman masuk KOPDES POS](docs/gambar/01-halaman-masuk.png)

Halaman masuk berisi dua kolom, yaitu email dan kata sandi, serta tombol Masuk. Setelah berhasil masuk, admin dibawa ke beranda yang hanya menampilkan menu sesuai perannya.

![Beranda admin nasional](docs/gambar/02-beranda.png)

Admin nasional mendapat menu Laporan Nasional, admin regional mendapat Laporan Regional, admin koperasi induk mendapat Laporan Keuangan, Produk & Harga, Pengadaan, Distribusi, Penjualan & Retur, Jatah Stok, dan Tutup Buku & SHU, dan admin unit mendapat Kasir Unit, Anggota & Simpanan, Distribusi, Penjualan & Retur, Stok Opname, dan Jatah Stok. Tombol Keluar di pojok atas mengakhiri sesi.

![Laporan nasional](docs/gambar/03-laporan-nasional.png)

![Laporan regional](docs/gambar/04-laporan-regional.png)

![Laporan keuangan koperasi induk](docs/gambar/05-laporan-keuangan.png)

![Kasir unit](docs/gambar/06-kasir-unit.png)

![Anggota dan simpanan](docs/gambar/07-anggota-simpanan.png)

![Pengadaan](docs/gambar/08-pengadaan.png)

![Distribusi](docs/gambar/09-distribusi.png)

![Tutup buku dan SHU](docs/gambar/10-tutup-buku.png)

![Produk dan harga](docs/gambar/11-produk-harga.png)

![Jatah stok](docs/gambar/12-jatah-stok.png)

![Stok opname](docs/gambar/13-stok-opname.png)

![Retur penjualan](docs/gambar/14-retur-penjualan.png)

## Masuk ke sistem

Setiap admin masuk dengan alamat email dan kata sandi yang diberikan oleh atasannya atau oleh admin nasional. Akun yang statusnya nonaktif atau diblokir tidak bisa masuk, walaupun kata sandinya benar. Jika salah memasukkan kata sandi lebih dari lima kali dalam satu menit, sistem akan menolak percobaan berikutnya sementara waktu. Tunggu satu menit, lalu coba lagi. Jika akun terkunci terus-menerus, hubungi atasan untuk memeriksa status akun.

Autentikasi dua faktor belum tersedia pada versi ini. Ini dijadwalkan untuk versi berikutnya, terutama untuk peran yang bisa melihat laporan keuangan dan menutup buku. Sampai itu tersedia, jaga kerahasiaan kata sandi dan jangan pernah memakai komputer bersama tanpa keluar dari akun setelah selesai bekerja.

## Admin nasional

Admin nasional adalah peran tertinggi. Lingkupnya seluruh Indonesia, dan perannya membentuk admin regional untuk setiap provinsi. Admin nasional mengelola data wilayah, yaitu provinsi, kabupaten, kecamatan, dan desa, serta mendaftarkan database regional untuk setiap provinsi yang sudah siap. Admin nasional juga bisa melihat laporan agregat nasional, yaitu total koperasi, unit, anggota aktif, penjualan bersih, dan simpanan dari seluruh provinsi, lengkap dengan rincian per provinsi.

Admin nasional tidak bisa melihat rincian transaksi, nama anggota, atau stok di tingkat unit. Laporan yang ditampilkan memang hanya angka agregat. Jika ada provinsi yang database regionalnya tidak bisa dihubungi, laporan akan menandainya dengan status tidak dapat dihubungi dan tetap menampilkan provinsi lain. Dalam kondisi seperti itu, periksa koneksi database regional provinsi tersebut sebelum menganggap angkanya lengkap.

## Admin regional

Admin regional bertanggung jawab atas satu provinsi. Peran ini dibentuk oleh admin nasional. Admin regional bisa melihat daftar koperasi di provinsinya beserta jumlah unit, anggota aktif, penjualan bersih, dan simpanan setiap koperasi. Laporan regional juga hanya berisi angka agregat, sehingga data pribadi anggota tidak ditampilkan.

Admin regional dapat membentuk admin koperasi induk untuk koperasi di provinsinya, tetapi tidak bisa membentuk admin nasional atau admin regional di provinsi lain. Admin regional tidak bisa mengubah stok, mencatat transaksi, atau menutup buku koperasi mana pun. Peran ini murni untuk pengawasan dan pembinaan.

Jika admin regional melihat koperasi dengan penjualan atau simpanan yang janggal, langkah yang tepat adalah menghubungi admin koperasi induk yang bersangkutan dan meminta penjelasan. Admin regional tidak punya izin untuk memperbaiki data koperasi itu sendiri.

## Admin koperasi induk

Admin koperasi induk mengelola satu koperasi dan membawahi unit-unitnya. Peran ini dibentuk oleh admin regional atau admin nasional. Admin koperasi induk memiliki beberapa tugas utama. Pertama, membuat pesanan pembelian ke pemasok dan menerima barangnya ke gudang koperasi induk, lengkap dengan kode batch dan tanggal kedaluwarsa. Kedua, membuat surat jalan untuk mengirim barang dari gudang induk ke gudang unit. Stok di gudang induk akan berkurang saat surat jalan dibuat, dan barang dikirim dengan urutan batch yang paling cepat kedaluwarsa lebih dulu.

Ketiga, admin koperasi induk membentuk admin unit di setiap desa atau kelurahan yang berada di bawahnya. Keempat, admin koperasi induk dapat membatalkan seluruh transaksi penjualan di unit yang berada di bawahnya. Pembatalan ini tidak bisa dilakukan oleh kasir atas transaksinya sendiri. Kelima, admin koperasi induk menyetujui atau menolak pengajuan kenaikan jatah stok dari unit, dan menetapkan batas tertinggi jatah yang boleh diajukan unit.

Admin koperasi induk bisa melihat neraca dan laporan laba rugi koperasinya, serta ringkasan simpanan dan jumlah anggota. Setelah tahun buku berakhir, admin koperasi induk menutup buku tahun itu dari layar Tutup Buku & SHU. Penutupan memindahkan pendapatan dan beban ke SHU dengan jurnal bertanggal 31 Desember, lalu membagi SHU sesuai persentase yang ditetapkan dalam AD/ART. Tahun yang sedang berjalan tidak bisa ditutup.

Ada satu batasan penting yang perlu dipahami. Admin koperasi induk tidak bisa mengubah stok di gudang unit, baik saat unit online maupun offline. Admin koperasi induk juga tidak bisa mencatat transaksi simpanan atau mendaftarkan anggota. Pendaftaran anggota dan transaksi simpanan hanya dilakukan oleh admin unit. Peran induk hanya melihat dan memberi persetujuan, sesuai keputusan bahwa koperasi pusat tidak merubah stok unit.

## Admin unit

Admin unit adalah peran yang paling sering dipakai, karena dipegang oleh kasir dan petugas di desa atau kelurahan. Admin unit melayani penjualan di kasir. Setiap penjualan dicatat dengan harga yang berlaku hari itu, dan pembayarannya harus sama persis dengan total. Pembayaran lewat transfer atau QRIS wajib mencatat nama penyedianya. Admin unit juga dapat melakukan retur sebagian barang dengan mencantumkan alasan. Retur tidak boleh melebihi jumlah yang sudah terjual dan belum diretur.

Admin unit menerima surat jalan dari koperasi induk. Saat surat jalan diterima, stok masuk ke gudang unit, dan tanggal kedaluwarsa setiap batch ikut terbawa. Surat jalan hanya bisa diterima sekali.

Admin unit juga melakukan stok opname, yaitu penghitungan fisik barang di gudang. Opname dimulai dengan mengambil foto saldo sistem, lalu petugas mengisi hitungan fisik untuk setiap barang. Selisih antara hitungan dan saldo akan dicatat sebagai koreksi saat opname diselesaikan. Setiap gudang hanya boleh punya satu opname yang sedang berjalan, dan opname yang sudah selesai tidak bisa diubah lagi. Selisih dicatat sebagai koreksi terhadap saldo terkini, sehingga penjualan yang terjadi selama penghitungan tidak tertimpa.

Di bagian anggota, admin unit mendaftarkan anggota baru di unitnya dengan nama, nomor telepon, dan alamat. Nomor anggota diberikan secara otomatis dan berurutan untuk seluruh koperasi, lalu tidak pernah dipakai ulang. Admin unit mencatat setoran dan penarikan simpanan pokok, wajib, dan sukarela. Penarikan tidak boleh melebihi saldo simpanan jenis yang sama. Simpanan pokok tidak bisa ditarik selama anggota masih terdaftar. Anggota yang sudah dinonaktifkan tidak bisa menerima transaksi simpanan lagi.

Admin unit juga bisa mengajukan kenaikan jatah stok. Pengajuan ini harus disetujui atau ditolak oleh admin koperasi induk sebelum berlaku. Saat offline, unit hanya boleh menjual sampai batas jatah yang sudah disetujui. Kenaikan yang masih menunggu keputusan belum bisa dipakai untuk menjual.

## Hal yang berlaku untuk semua peran

Setiap tindakan yang mengubah data meninggalkan jejak di sistem, misalnya siapa yang membuat transaksi dan kapan. Jejak itu tidak bisa dihapus lewat antarmuka. Koreksi selalu dilakukan dengan transaksi baru, bukan dengan menghapus transaksi lama. Dengan begitu, riwayat tetap utuh dan bisa diperiksa.

Jika Anda merasa punya izin yang berlebihan, atau tidak punya izin yang dibutuhkan untuk pekerjaan Anda, jangan mencoba jalan pintas. Laporkan ke admin di atas Anda, karena perubahan izin hanya boleh dilakukan oleh peran yang berwenang untuk membentuknya.

## Yang belum tersedia pada versi ini

Autentikasi dua faktor untuk peran keuangan dijadwalkan untuk versi berikutnya. Jejak audit untuk tindakan sensitif, pembatasan percobaan masuk per akun, dan kebijakan kata sandi sudah diterapkan, begitu pula kasir offline dan transfer paket lewat flashdisk. Fungsi administrasi dan penyiapan, yaitu pengelolaan akun dan peran, pendaftaran koperasi, unit, dan gudang, impor data wilayah, penerbitan token API, dan rekonsiliasi, belum punya layar web dan masih dijalankan lewat perintah di server.

Persentase pembagian SHU di dalam sistem masih berupa contoh, karena pembagian yang sebenarnya mengikuti AD/ART setiap koperasi. Metode penilaian persediaan untuk HPP juga masih menggunakan harga beli terakhir, bukan FIFO atau rata-rata bergerak. Keduanya perlu dikonfirmasi sebelum dipakai untuk koperasi sungguhan.
