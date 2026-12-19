<?php

/*
|--------------------------------------------------------------------------
| Peran, izin, dan siapa yang boleh membentuk peran apa
|--------------------------------------------------------------------------
|
| Ini adalah satu-satunya sumber untuk daftar peran awal. Seeder akan membacanya,
| dan layanan penetapan peran juga memakai aturan "can_assign" dari sini.
|
| can_assign: daftar peran yang boleh dibentuk oleh pemegang peran ini,
| di cakupan yang sama dengan cakupan peran pembentuknya.
|
| scope: jenis cakupan yang wajib dipakai peran ini. Admin koperasi induk dan admin unit
| selalu terikat pada satu organisasi, bukan pada provinsi.
*/

return [
    'cadangan' => [
        'folder' => env('KOPDES_CADANGAN_FOLDER', storage_path('app/cadangan')),
        'simpan_hari' => (int) env('KOPDES_CADANGAN_SIMPAN_HARI', 14),
        'dump_binary' => env('KOPDES_DUMP_BINARY', 'mariadb-dump'),
    ],


    // Diskon penjualan. Hanya pemegang izin penjualan.diskon (manajer unit) yang boleh memberinya, dengan batas
    // persentase dari subtotal dan alasan wajib diisi. Setiap pemberian dicatat di log_diskon.
    'penjualan' => [
        'diskon_maks_persen' => 50,
    ],

    // PPN dihitung dari dasar setelah diskon dan ditambahkan ke harga. PPh tidak dipungut dari penjualan unit.
    'pajak' => [
        'ppn_persen' => 11,
    ],

    // Jadwal rotasi kunci manajer. Kunci yang sudah melewati masa berlaku ditandai jatuh tempo, tetapi tidak
    // dicabut otomatis. Penggantian tetap dilakukan lewat serah terima fisik.
    'kunci' => [
        'masa_berlaku_hari' => 365,
        'peringatan_hari' => 30,
    ],

    'scope_types' => ['national', 'regional', 'organization'],

    'roles' => [

        'admin_nasional' => [
            'label' => 'Admin Nasional',
            'scope' => 'national',
            'permissions' => ['wilayah.kelola', 'wilayah.lihat', 'laporan.nasional.lihat', 'peran.tetapkan'],
            'can_assign' => ['admin_regional'],
        ],

        'admin_regional' => [
            'label' => 'Admin Regional',
            'scope' => 'regional',
            'permissions' => ['wilayah.lihat', 'koperasi.lihat', 'stok.lihat', 'peran.tetapkan', 'laporan.regional.lihat'],
            'can_assign' => ['admin_kopdes_induk'],
        ],

        'admin_kopdes_induk' => [
            'label' => 'Admin Kopdes Induk',
            'scope' => 'organization',
            'permissions' => ['unit.lihat', 'stok.lihat', 'keuangan.lihat', 'keuangan.tutup_buku', 'peran.tetapkan', 'batas.tetapkan', 'stok.setujui_kenaikan_jatah', 'penjualan.batalkan', 'pengadaan.kelola', 'distribusi.kelola', 'produk.kelola'],
            'can_assign' => ['admin_unit'],
        ],

        'admin_unit' => [
            'label' => 'Admin Unit Desa/Kelurahan',
            'scope' => 'organization',
            'permissions' => ['penjualan.buat', 'penjualan.diskon', 'penjualan.retur', 'stok.ajukan_kenaikan_jatah', 'stok.opname', 'stok.terima', 'anggota.kelola', 'simpanan.catat'],
            'can_assign' => [],
        ],

    ],

    /*
     * Pembagian SHU. Persentase ini ditentukan oleh AD/ART setiap koperasi, bukan oleh aturan teknis.
     * Nilai di bawah ini hanya contoh dan HARUS dikonfirmasi sebelum dipakai untuk koperasi sungguhan.
     * Jumlah seluruh persentase harus 100. Kategori 'cadangan' menerima sisa pembulatan.
     */
    'shu' => [
        'persen' => [
            'jasa_anggota' => 40,
            'pengurus_pengawas' => 5,
            'pendidikan' => 5,
            'sosial' => 5,
            'pengembangan' => 5,
        ],
    ],
];
