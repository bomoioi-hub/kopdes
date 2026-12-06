# Catatan Keputusan

Dokumen ini mencatat keputusan desain yang sudah disetujui oleh pemilik proyek, beserta alasan singkatnya. Keputusan baru sebaiknya ditambahkan di bagian bawah dengan tanggal.

## 2026-12-05: Akun pengguna dikelola di pusat nasional

Data akun, peran, dan hak akses hanya dikelola di database nasional. Database regional menyimpan salinan yang diperlukan untuk bekerja. Alasannya, hanya ada satu tempat untuk mencabut akses seseorang, dan audit lebih mudah dilakukan.

## 2026-12-05: Jatah stok ditetapkan oleh koperasi induk (sebagian sudah diganti)

Setiap unit memiliki jatah stok yang ditetapkan oleh koperasi induknya. Saat offline, unit hanya boleh menjual sampai batas jatahnya. Alasannya, dua unit tidak bisa menjual barang yang sama secara bersamaan tanpa saling mengetahui.

Keputusan ini diubah pada tanggal yang sama. Perubahan jatah stok saat offline dilakukan oleh koperasi desa atau kelurahan itu sendiri, bukan oleh koperasi induk. Yang tetap berlaku adalah aturan bahwa unit tidak boleh menjual melebihi jatahnya ketika offline.

## 2026-12-05: Koperasi pusat hanya melihat, tidak mengubah stok unit

Koperasi pusat (induk) tidak dapat mengubah atau membatalkan stok unit, baik saat unit offline maupun online. Koperasi pusat hanya dapat menampilkan data dan informasi dari unit-unit di bawahnya. Keputusan ini menggantikan aturan sebelumnya bahwa koperasi induk menetapkan jatah stok unit.

## 2026-12-05: Batas kenaikan jatah stok unit ditentukan koperasi pusat

Koperasi desa atau kelurahan (unit) boleh menaikkan jatahnya sendiri, tetapi hanya sampai batas tertentu. Batas itu ditentukan oleh koperasi pusat berdasarkan laporan yang sudah diterima pusat sebelumnya.

Setiap kenaikan jatah, baik saat online maupun offline, harus diajukan terlebih dahulu. Kenaikan baru berlaku setelah atasannya menyetujui atau menolak pengajuan tersebut. Dalam pengaturan ini, koperasi pusat tetap tidak mengubah stok langsung, tetapi keputusannya menentukan apakah kenaikan jatah unit berlaku atau tidak.

Selama unit offline, pengajuan kenaikan belum bisa diputuskan. Unit hanya boleh menjual sesuai jatah yang sudah disetujui sebelumnya, dan kenaikan yang diajukan belum berlaku sampai unit kembali online dan keputusan atasannya keluar.

## 2026-12-05: Tabel users di regional berisi salinan sebagian

Database regional hanya menyimpan bagian data akun yang penting untuk bekerja di wilayahnya, bukan salinan penuh dari database nasional. Data akun yang lengkap tetap hanya ada di nasional.

## 2026-12-05: QRIS bersifat umum

Pembayaran QRIS dapat berasal dari bank atau payment gateway mana pun. Karena itu, tabel payments tidak boleh dirancang untuk satu penyedia saja, dan nama penyedia harus disimpan sebagai data pada setiap pembayaran. Pemilihan penyedia resmi yang menerima pembayaran QRIS tetap perlu diverifikasi ke sumber resmi sebelum integrasi dibangun.

## 2026-12-05: Cara kerja branch

Repositori memakai branch main dan develop. Pekerjaan baru dikerjakan di branch feature atau bugfix, lalu digabung ke develop lewat pull request. Main hanya berisi versi yang sudah diuji.

## 2026-12-05: Autentikasi dua faktor dan catatan audit ditunda ke versi 2

Autentikasi dua faktor untuk peran yang bisa melihat laporan keuangan dan menutup buku, serta catatan audit untuk tindakan sensitif seperti perubahan peran dan penutupan buku, ditunda ke versi 2. Versi 1 memakai kata sandi dengan pembatasan percobaan login. Panduan penggunaan untuk setiap admin ada di PANDUAN_PENGGUNA.md dan menjelaskan batasan ini kepada pengguna.

## 2026-12-05 (pemegang kunci paket transfer)

Setiap manajer kopdes memegang pasangan kunci sendiri. Kunci privat tetap berada di perangkat manajer, sedangkan kunci publik didaftarkan ke tabel manager_public_keys di database nasional. Paket transfer dienkripsi dengan sealed box untuk kunci publik penerima, lalu ciphertext dan id paket ditandatangani dengan Ed25519 oleh pengirim. Impor memverifikasi tanda tangan lebih dulu sebelum membuka isi, dan pengirim harus tetap memiliki izin penjualan di unit tersebut. Kebijakan ini belum mencakup pencabutan kunci, rotasi kunci, dan penyimpanan kunci privat di perangkat. Ketiganya perlu diputuskan sebelum paket dipakai di lapangan.

## 2026-12-05 (revisi): kunci diterbitkan koperasi pusat

Revisi atas keputusan pemegang kunci di atas. Pasangan kunci tidak dibangkitkan oleh manajer sendiri, melainkan diterbitkan oleh koperasi induk. Hanya admin koperasi induk yang memiliki izin peran.tetapkan atas organisasi target yang boleh menerbitkan kunci, dan target harus memiliki peran langsung di organisasi tersebut. Kunci privat dikembalikan sekali kepada pemberi untuk diserahkan kepada manajer, dan tidak disimpan di database nasional. Konsekuensinya, pusat sempat melihat kunci privat saat penerbitan, sehingga tanda tangan membuktikan paket berasal dari kunci yang diterbitkan pusat, bukan verifikasi terpisah atas manajer tertentu. Cara penyerahan kunci privat yang aman kepada manajer dan pencabutan kunci belum diputuskan.

## 2026-12-05 (penyerahan kunci privat)

Kunci privat yang diterbitkan koperasi induk diserahkan kepada manajer melalui perangkat fisik yang disediakan koperasi pusat. Sebelum dibawa, kunci dibungkus dengan kata sandi minimal 8 karakter memakai Argon2id dan secretbox, sehingga perangkat yang hilang tidak langsung membocorkan kunci. Pusat hanya menyimpan kunci privat dalam memori saat penerbitan, lalu menyerahkannya dalam bentuk bundel terkunci. Pembuatan dan pencatatan perangkat fisik dilakukan di luar aplikasi. Pencabutan kunci dan rotasi berkala belum diputuskan.

## 2026-12-05 (pencabutan kunci)

Admin koperasi induk yang memiliki izin peran.tetapkan atas organisasi manajer dapat mencabut kunci manajer tersebut. Kunci yang dicabut tidak lagi dipakai untuk memverifikasi paket baru, sehingga paket yang ditandatangani dengannya ditolak saat impor. Paket yang sudah diimpor sebelum pencabutan tetap tersimpan di staging. Rotasi kunci berkala belum diputuskan.

## 2026-12-05 (serah terima kunci saat manajer diganti)

Manajer yang mundur wajib mengembalikan kunci kepada koperasi pusat sebelum mundur. Pengganti hanya menerima kunci baru dari koperasi pusat setelah kunci manajer lama dicabut. Penggantian dilakukan melalui satu alur yang mencabut kunci lama, mencatat waktu pengembalian di manajer_serah_terima, lalu menerbitkan kunci untuk pengganti dalam satu transaksi. Pengganti yang sudah memiliki kunci aktif ditolak, dan manajer lama yang tidak memiliki kunci aktif juga ditolak. Pengembalian fisik kunci dicatat oleh pusat ketika alur ini dijalankan, sehingga pencatatan bergantung pada kejujuran pusat sendiri.

## 2026-12-05 (urutan penggantian manajer)

Urutan penggantian manajer diperjelas. Pertama, pemberi harus memiliki izin atas organisasi tersebut. Kedua, akun pengganti harus sudah memiliki peran di organisasi itu, dan belum memiliki kunci aktif. Ketiga, kunci manajer lama dinonaktifkan dan perubahan ini langsung tersimpan. Keempat, baru kunci untuk pengganti diterbitkan, lalu penggantian dicatat. Jika pengecekan pada langkah kedua gagal, kunci lama tidak dinonaktifkan. Jika penerbitan kunci untuk pengganti gagal setelah kunci lama dinonaktifkan, kunci lama tetap nonaktif, dan pusat bisa menerbitkan ulang untuk pengganti.
## 2026-12-05 (sinkronisasi otomatis)

Penjualan offline dikirim otomatis setiap 15 menit oleh perintah kopdes:sinkron-tertunda. Node hanya menjalankan perintah ini jika variabel KOPDES_UNIT_ORGANIZATION_ID sudah diisi. Jika database regional belum bisa dihubungi, perintah hanya mencatat peringatan dan dicoba lagi pada jadwal berikutnya. Penjualan yang harganya berubah atau stoknya tidak cukup tetap tertunda dan alasannya dicatat.

## 2026-12-05 (penerapan paket transfer)

Paket transfer yang sudah lolos impor diterapkan menjadi penjualan resmi lewat PenerapanPaketService. Setiap penjualan memakai kunci idempotensi dari paket sehingga penerapan ulang aman. Penjualan yang harga pusatnya berubah atau stoknya tidak cukup tetap tertahan dengan alasan tercatat, dan bisa dicoba lagi setelah masalahnya selesai. Paket ditandai diterapkan hanya jika seluruh penjualannya sudah diterapkan. Keputusan untuk memperlakukan selisih harga sebagai tertahan, bukan ditolak otomatis, mengikuti aturan sinkronisasi penjualan offline.

## 2026-12-05 (operasi kunci lewat perintah terminal)

Ekspor dan impor paket dijalankan lewat perintah terminal kopdes:paket-ekspor dan kopdes:paket-impor, bukan lewat peramban. Alasannya, kunci privat manajer harus tetap berada di perangkat manajer, dan layar web berarti kunci harus diunggah ke server. Bundel kunci dibaca dari berkas lokal, dan kata sandinya diketik langsung di terminal sehingga tidak tercatat di riwayat perintah. Impor dengan opsi --terapkan langsung menerapkan paket ke penjualan resmi. Layar web hanya menampilkan status paket dan tanda terima.

## 2026-12-05 (API baca tahap 1)

Aplikasi terhubung memakai token API yang disimpan dalam bentuk hash SHA-256 di tabel api_tokens, dengan masa berlaku 30 hari. Token diterbitkan dan dicabut lewat perintah kopdes:token-api di server oleh admin nasional, sehingga token asli tidak pernah tampil di peramban. Setiap permintaan tetap diperiksa lewat AccessChecker, dan tahap ini hanya membuka dua endpoint baca: daftar organisasi yang boleh dilihat, dan saldo stok per unit. Stok per organisasi induk ditolak dengan 422, karena stok selalu dibaca per unit. Autentikasi memakai akun KOPDES, bukan sistem masuk tunggal kementerian.

## 2026-12-05 (waktu transaksi dan ringkasan penjualan)

Setiap penjualan menyimpan waktu transaksi aslinya di kolom waktu_transaksi. Penjualan offline bisa masuk ke pusat berhari-hari setelah terjadi, sehingga created_at, yaitu waktu masuk ke database, tidak dipakai untuk menentukan periode. Ringkasan penjualan per periode membaca COALESCE(waktu_transaksi, created_at) sehingga data lama tetap terbaca. Pengembalian dana dihitung menurut tanggal pengembalian dicatat, sehingga pembatalan di periode lain tidak mengubah periode yang sedang dilihat. Ringkasan dibatasi satu tahun dan hanya tersedia per unit.

## 2026-12-05 (tanda terima paket)

Setiap paket impor mencatat akun kasir pengirimnya, dan kantor pusat bisa mencetak tanda terima dari web. Tanda terima memuat nomor paket, checksum, pengirim, waktu diterima, serta rincian setiap penjualan dengan kunci idempotensi, waktu transaksi asli, total, bayar, kembalian, dan status penerapan. Layar ini hanya membaca data, dan hanya bisa dibuka oleh akun yang memiliki izin unit.lihat pada organisasi unit tersebut.

## 2026-12-05 (jadwal rotasi dan bukti penyerahan kunci)

Setiap kunci manajer berlaku 365 hari, dengan peringatan 30 hari sebelum jatuh tempo. Nilai ini ada di konfigurasi dan bisa diubah. Kunci yang jatuh tempo hanya ditandai, tidak dicabut otomatis, karena penggantian harus lewat serah terima fisik. Perintah kopdes:kunci-jatuh-tempo menampilkan kunci yang perlu perhatian dan tidak mengubah apa pun. Setiap penyerahan (terbit) dan pengembalian (kembali) perangkat dicatat dengan nomor berita acara di bukti_penyerahan_kunci. Penyerahan hanya bisa dicatat untuk akun yang sudah memiliki kunci aktif. Penerbitan ulang setelah pencabutan kini mengembalikan kunci ke status aktif.

## 2026-12-05 (penerbitan kunci lewat perintah pusat)

Kunci manajer diterbitkan lewat perintah kopdes:kunci-terbitkan di server pusat, bukan lewat web. Pasangan kunci dibuat di sini, dibungkus dengan kata sandi yang diketik dua kali di terminal, lalu ditulis ke berkas bundel yang diserahkan lewat perangkat fisik. Kunci privat tidak pernah dikirim lewat jaringan atau ditampilkan di peramban. Pendaftaran kunci publik dan pencatatan bukti penyerahan dilakukan dalam satu transaksi. Jika transaksi gagal, berkas bundel yang baru dibuat dihapus, sehingga tidak ada kunci privat yang tertinggal tanpa pendaftaran. Berkas bundel yang sudah ada tidak pernah ditimpa. Berkas di server wajib dihapus setelah disalin ke perangkat.

## 2026-12-05 (diskon penjualan)

Diskon hanya boleh diberikan oleh pemegang izin penjualan.diskon, yaitu manajer unit (peran admin unit). Alasan wajib diisi. Besarnya tidak boleh melebihi 50 persen dari subtotal, dan batas ini ada di konfigurasi. Setiap diskon dicatat di log_diskon bersama kasir, nilai, persentase, dan alasan. Aturan yang sama berlaku saat penjualan offline dibuat, saat disinkronkan, dan saat paket transfer diterapkan, sehingga tidak ada jalur yang melewatinya. Pajak PPh dan PPN belum dibuat karena tarif dan cara penerapannya belum ditetapkan.

## 2026-12-05 (pembayaran non-tunai offline)

Penjualan offline sekarang menerima transfer dan QRIS selain tunai. Penjualan non-tunai dicatat lunas pas tanpa uang kembalian, dan wajib menyebut penyedia (nama bank atau penyedia QRIS), mengikuti aturan yang sudah berlaku di pusat. Metode dan penyedia disimpan di penjualan lokal, dikirim ke pusat sebagai pembayaran yang sama saat sinkronisasi, dan dibawa dalam paket transfer agar penerapan di pusat mencatat metode yang benar. Penjualan lama tanpa metode dianggap tunai.

## 2026-12-05 (pengecekan data ganda dan rekonsiliasi)

Kunci idempotensi di pusat sebelumnya hanya dicek per koperasi. Jika dua unit dalam satu koperasi memakai kunci yang sama, penjualan kedua diabaikan diam-diam dan dianggap sudah tercatat. Sekarang kunci yang sama hanya boleh dipakai ulang oleh unit yang sama, yaitu untuk pengiriman ulang. Jika kunci itu milik unit lain, penjualan ditolak dengan pesan yang jelas dan tetap tertunda untuk ditinjau. Rekonsiliasi lokal membandingkan penjualan unit dengan pusat berdasarkan kunci dan membedakan cocok, total berbeda, belum terkirim, hilang di pusat, dan hanya di pusat. Pembandingan hanya membaca data. Koneksi yang putus di tengah pengiriman meninggalkan penjualan yang belum sampai sebagai tertunda dengan alasannya, dan pengiriman ulang tidak menggandakan penjualan yang sudah masuk.

## 2026-12-05 (tahap 9: keamanan lanjutan)

Pembatasan login dipasang per akun di samping per alamat, karena pembatasan per alamat saja bisa dilewati dengan banyak alamat. Tindakan sensitif dicatat di tabel audit_log yang hanya ditambah, tanpa kata sandi atau token asli dalam rinciannya. Kebijakan kata sandi diterapkan lewat perintah kopdes:atur-sandi di server, dan tidak diterapkan saat masuk, sehingga akun lama tidak terkunci keluar. Pencabutan token dan kunci dari terminal belum mencantumkan pelaku, dan ini dicatat sebagai sisa di AUDIT_KEAMANAN.md.

## 2026-12-06 (cadangan harian dan panduan pemulihan)

Cadangan dibuat dengan mariadb-dump yang dialirkan langsung ke berkas gzip, lalu dicatat dengan SHA-256 di manifest.json. Cadangan yang gagal dihapus seluruhnya, supaya folder yang ada selalu berarti cadangan lengkap. Kredensial dibaca dari konfigurasi koneksi dan dikirim lewat variabel lingkungan, bukan argumen perintah. Pemulihan tidak diotomatiskan, karena penimpaan database produksi harus dilakukan admin secara sadar; panduannya ada di docs/PEMULIHAN.md. Pelaku pada perintah token dicatat lewat opsi --oleh, sehingga pencabutan dari terminal kini tercatat atas nama admin.
## 2026-12-05 (tahap 8: peta persebaran, ekspor CSV, dan dashboard)

Laporan nasional dan regional kini bisa diunduh sebagai CSV. Isinya hanya angka agregat yang sudah dibaca AnalitikService, sehingga aturan privasi laporan berlaku juga untuk berkas unduhan. Sel teks yang diawali karakter rumus diberi apostrof agar nama koperasi tidak bisa dijalankan sebagai rumus saat dibuka di spreadsheet. Peta persebaran menampilkan koperasi yang sudah memiliki koordinat, dengan nama dan jumlah unit serta anggota aktif, tanpa data anggota. Koordinat diisi lewat perintah kopdes:koordinat-koperasi di server, sama seperti perintah administrasi lainnya, dan dibatasi pada rentang bumi yang valid. Dashboard tetap berupa menu dan halaman laporan yang sudah ada, tanpa widget baru.
## 2026-12-06 (skenario wajib: stok tidak negatif)

Stok negatif akibat transaksi bersamaan dicegah dengan mengunci baris gudang (FOR UPDATE) sebelum saldo diperiksa dan pergerakan dicatat. Tes StokBersamaanTest membuktikan dua hal yang bisa diuji dalam satu proses: kunci dipasang sebelum insert, dan pengeluaran melebihi saldo ditolak tanpa meninggalkan saldo negatif. Uji bersamaan sungguhan dari dua proses terpisah belum dilakukan dan memerlukan server dengan beban nyata.

## 2026-12-06 (persiapan hosting)

Akun uji dihapus dari DatabaseSeeder, karena seeder utama bisa dijalankan di server produksi. Admin nasional pertama dibuat dengan kopdes:pasang-admin, yang hanya bisa dijalankan selama belum ada admin nasional. Database regional didaftarkan lewat kopdes:daftar-regional dengan kata sandi diminta lewat prompt dan disimpan terenkripsi; pendaftaran dibatalkan jika koneksinya gagal. Migrasi ke semua database dijalankan satu perintah, kopdes:migrasi. Data wilayah diimpor dari berkas CSV dengan kopdes:impor-wilayah. Halaman galat memakai bahasa yang ramah dan tidak membocorkan detail teknis. HTTPS dan proxy dikonfigurasi lewat .env, dan panduan pemasangan ada di docs/DEPLOY.md.
