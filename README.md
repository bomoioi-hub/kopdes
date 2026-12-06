# KOPDES POS

KOPDES POS adalah aplikasi untuk membantu koperasi desa dan kelurahan di Indonesia mengelola kegiatan hariannya. Aplikasi ini mencakup kasir (point of sale), stok barang, pembelian, distribusi barang ke unit, data anggota, simpanan, dan pembukuan keuangan. Data dari setiap unit juga bisa dikumpulkan secara berjenjang sampai ke tingkat provinsi dan nasional, sehingga pemerintah dan pengurus koperasi bisa melihat gambaran besar tanpa harus meminta laporan satu per satu.

## Siapa yang memakai aplikasi ini

Aplikasi ini dibagi menjadi empat lapisan. Lapisan pertama adalah pusat nasional, yang mengatur aturan main aplikasi dan melihat ringkasan seluruh provinsi. Lapisan kedua adalah regional (provinsi), yang mengurus koperasi-koperasi di wilayahnya saja. Lapisan ketiga adalah koperasi induk, yaitu badan usaha koperasi yang membawahi beberapa unit, mengurus gudang utama, pembelian, dan keuangan. Lapisan keempat adalah unit di desa atau kelurahan, tempat kasir melayani pembeli dan petugas mencatat stok sehari-hari.

Setiap orang hanya melihat menu dan data sesuai perannya. Kasir di sebuah unit, misalnya, tidak bisa melihat data unit lain, dan admin regional tidak bisa membuka data provinsi lain.

## Prinsip dasar

Aplikasi ini menganut satu prinsip yang mudah diingat: satu platform nasional, database regional yang terpisah, operasional koperasi yang tersebar, dan sinkronisasi yang terintegrasi. Artinya, setiap provinsi menyimpan datanya sendiri, setiap unit bekerja secara mandiri, dan semuanya tetap bisa dikonsolidasikan ketika terhubung.

## Bagaimana kalau internet mati

Kasir tetap bisa berjualan walaupun internet terputus. Transaksi disimpan di komputer lokal unit tersebut dan diberi nomor unik, lalu dikirim ke server ketika koneksi kembali. Transaksi di komputer lokal tidak akan dihapus sebelum server benar-benar mengonfirmasi bahwa data sudah diterima. Selama internet mati, angka yang tampil di dashboard nasional tidak dianggap final, dan akan ditandai sebagai belum terkonsolidasi.

Jika tidak ada internet sama sekali tetapi ada kebutuhan memindahkan data, aplikasi menyediakan jalur melalui flashdisk. Data dikemas, dienkripsi, dan diberi tanda tangan digital, sehingga file yang diubah di tengah jalan akan ditolak oleh penerima.

## Keputusan yang sudah disepakati

Data akun pengguna dikelola secara terpusat di tingkat nasional, sehingga hanya ada satu sumber kebenaran untuk siapa yang boleh masuk dan dengan peran apa. Regional hanya menyimpan salinan yang diperlukan untuk bekerja.

Jatah stok setiap unit ditetapkan oleh koperasi induknya. Ketika sebuah unit sedang offline, unit hanya boleh menjual sampai batas jatahnya, sehingga dua unit tidak bisa menjual barang yang sama secara bersamaan.

## Status pengerjaan

Aplikasi sudah mencakup kasir offline dan sinkronisasi, transfer paket dengan enkripsi, pengelolaan kunci manajer, API baca, diskon dan PPN, pembayaran non-tunai, rekonsiliasi, peta persebaran, ekspor CSV, jejak audit, dan cadangan harian. Urutan tahap-tahapnya ada di ROADMAP.md, dan keputusan-keputusan desain tercatat di DECISIONS.md.

Untuk pemasangan di hosting, ikuti docs/DEPLOY.md. Prosedur cadangan dan pemulihan ada di docs/PEMULIHAN.md, dan catatan keamanan ada di AUDIT_KEAMANAN.md.

## Catatan

Dokumen master yang menjadi dasar proyek ini memuat banyak ketentuan, termasuk aturan SHU, pelindungan data anggota, dan integrasi QRIS. Ketentuan-ketentuan tersebut perlu diverifikasi lagi ke sumber resmi sebelum diterapkan dalam kode.
