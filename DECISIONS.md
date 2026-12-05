# Catatan Keputusan

Dokumen ini mencatat keputusan desain yang sudah disetujui oleh pemilik proyek, beserta alasan singkatnya. Keputusan baru sebaiknya ditambahkan di bagian bawah dengan tanggal.

## 2026-12-05: Akun pengguna dikelola di pusat nasional

Data akun, peran, dan hak akses hanya dikelola di database nasional. Database regional menyimpan salinan yang diperlukan untuk bekerja. Alasannya, hanya ada satu tempat untuk mencabut akses seseorang, dan audit lebih mudah dilakukan.

## 2026-12-05: Jatah stok ditetapkan oleh koperasi induk

Setiap unit memiliki jatah stok yang ditetapkan oleh koperasi induknya. Saat offline, unit hanya boleh menjual sampai batas jatahnya. Alasannya, dua unit tidak bisa menjual barang yang sama secara bersamaan tanpa saling mengetahui.

## 2026-12-05: Cara kerja branch

Repositori memakai branch main dan develop. Pekerjaan baru dikerjakan di branch feature atau bugfix, lalu digabung ke develop lewat pull request. Main hanya berisi versi yang sudah diuji.
