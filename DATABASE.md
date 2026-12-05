# Rancangan Database KOPDES POS

Dokumen ini menjelaskan tabel-tabel yang akan dibuat di database, untuk apa setiap kelompok tabel dipakai, dan aturan yang harus dipatuhi. Nama tabel mengikuti dokumen master. Ini adalah rancangan awal dan bisa berubah setelah diperiksa bersama.

## Tiga jenis database

Aplikasi memakai tiga database yang saling terhubung. Database nasional menyimpan aturan main, daftar wilayah, daftar akun, dan ringkasan seluruh negeri. Database regional satu per provinsi (misalnya kopdes_regional_12 untuk Sumatera Utara) menyimpan data operasional koperasi di wilayah itu. Database lokal (SQLite) berada di komputer setiap unit dan dipakai saat unit berjalan tanpa internet.

Pemisahan ini punya tujuan yang jelas. Admin nasional tidak otomatis bisa mengubah transaksi koperasi, dan regional tidak bisa membuka data regional lain, karena keduanya berada di database yang berbeda.

## Database nasional

Database ini berisi akun dan peran sebagai sumber kebenaran, sesuai keputusan yang sudah disetujui. Database regional hanya menyimpan salinan sebagian dari data akun, yaitu bagian yang penting untuk bekerja di wilayahnya, seperti nama, peran, dan unit tempat bertugas. Tabel users, roles, permissions, dan user_roles menyimpan siapa yang boleh masuk dan dengan hak apa. Tabel provinces, regencies, districts, dan villages menyimpan daftar wilayah Indonesia sampai tingkat desa. Tabel organizations dan organization_hierarchy menyimpan struktur koperasi induk dan unitnya. Tabel regional_databases dan regional_database_credentials mencatat database regional beserta kunci aksesnya yang disimpan terenkripsi. Tabel national_products, product_categories, dan regional_product_mappings menyimpan master produk tingkat nasional. Tabel national_aggregates menyimpan angka ringkasan untuk dashboard nasional. Tabel regional_sync_logs mencatat riwayat sinkronisasi dari setiap regional. Tabel api_clients, event_registry, system_settings, dan audit_logs mengatur integrasi, daftar kejadian sistem, pengaturan umum, dan jejak aktivitas.

## Database regional

Database regional adalah bagian terbesar, dibagi ke dalam beberapa kelompok. Kelompok identitas berisi cooperatives, cooperative_units, dan cooperative_users, yaitu koperasi, unitnya, dan pengguna yang bertugas di sana. Kelompok produk berisi products, product_units, product_barcodes, product_prices, dan suppliers. Kelompok inventory berisi warehouses dan warehouse_stocks untuk gudang, stock_movements sebagai satu-satunya catatan perubahan stok, stock_batches untuk batch dan tanggal kedaluwarsa, stock_opnames untuk pengecekan fisik, dan stock_allocations untuk jatah stok per unit.

Kelompok POS berisi sales dan sale_items untuk transaksi, payments dan payment_methods untuk pembayaran, cash_registers dan cash_shifts untuk kasir dan shift, serta sale_returns dan sale_return_items untuk retur. Kelompok pengadaan berisi purchase_orders, purchase_order_items, stock_requests, dan stock_request_items. Kelompok distribusi berisi shipments (surat jalan), shipment_items, shipment_receipts (penerimaan barang), dan distribution_histories.

Kelompok keanggotaan berisi cooperative_members (anggota koperasi), member_savings_types (jenis simpanan), dan member_savings_transactions. Pelanggan umum yang belum menjadi anggota tidak disimpan di sini, sesuai ketentuan dokumen master. Kelompok akuntansi berisi accounts (bagan akun), journals, journal_entries, cash_transactions, dan financial_periods. Kelompok sinkronisasi berisi local_devices, device_credentials, device_public_keys, device_revocations, sync_events, sync_receipts, transfer_packages, transfer_package_items, import_jobs, import_staging, import_errors, import_receipts, dan reconciliation_logs. Kelompok audit berisi audit_logs, approval_requests, approval_histories, notifications, dan attachments.

## Database lokal di setiap unit

Database lokal memakai SQLite dan berisi salinan yang diperlukan agar kasir bisa bekerja tanpa internet. Isinya meliputi local_users, local_products, local_sales, local_sale_items, local_payments, local_inventory, local_stock_movements, local_outbox (antrean transaksi yang menunggu dikirim), local_sync_status, local_transfer_history, dan local_audit_logs. Setiap data di sini membawa cooperative_id, unit_id, region_id, dan device_id.

## Aturan yang berlaku di semua database

Setiap transaksi dan kejadian diberi UUID global, bukan hanya nomor urut lokal. Alasannya, nomor urut dari dua komputer yang berbeda bisa bentrok ketika digabungkan. Stok hanya boleh berubah melalui stock_movements, sehingga selalu ada jejak dari mana angka itu berasal. Transaksi yang sudah tercatat tidak boleh dihapus; koreksi dilakukan dengan transaksi pembalik yang juga tercatat. Jurnal akuntansi harus seimbang antara debit dan kredit. Password dan kunci privat tidak pernah disimpan dalam tabel atau berkas manifest.

## Pertanyaan yang masih terbuka

Tidak ada lagi pertanyaan terbuka dalam rancangan ini. Semua keputusan sudah dicatat di DECISIONS.md. Tabel users di regional hanya berisi salinan sebagian dari data akun. Perubahan jatah stok, baik saat offline maupun online, hanya dilakukan oleh koperasi desa atau kelurahan. Unit boleh menaikkan jatahnya hanya sampai batas yang ditentukan koperasi pusat berdasarkan laporan sebelumnya, dan setiap kenaikan harus diajukan lalu disetujui atau ditolak oleh atasannya, baik saat online maupun offline. Pengajuan ini dicatat di tabel approval_requests dan riwayat keputusannya di approval_histories. Koperasi pusat hanya dapat melihat data dan informasi dari unit-unit di bawahnya, dan tidak dapat mengubah atau membatalkan stok. QRIS dibuat umum, sehingga pembayaran bisa datang dari bank atau payment gateway mana pun, dan tabel payments tidak boleh bergantung pada satu penyedia tertentu.
