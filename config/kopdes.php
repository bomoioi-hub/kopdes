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
| dengan cakupan yang sama dengan cakupan peran pembentuknya.
*/

return [

    'scope_types' => ['national', 'regional', 'organization'],

    'roles' => [

        'admin_nasional' => [
            'label' => 'Admin Nasional',
            'permissions' => ['wilayah.kelola', 'wilayah.lihat', 'laporan.nasional.lihat', 'peran.tetapkan'],
            'can_assign' => ['admin_regional'],
        ],

        'admin_regional' => [
            'label' => 'Admin Regional',
            'permissions' => ['wilayah.lihat', 'koperasi.lihat', 'stok.lihat', 'peran.tetapkan'],
            'can_assign' => ['admin_kopdes_induk'],
        ],

        'admin_kopdes_induk' => [
            'label' => 'Admin Kopdes Induk',
            'permissions' => ['unit.lihat', 'stok.lihat', 'keuangan.lihat', 'anggota.kelola', 'peran.tetapkan'],
            'can_assign' => ['admin_unit'],
        ],

        'admin_unit' => [
            'label' => 'Admin Unit Desa/Kelurahan',
            'permissions' => ['penjualan.buat', 'stok.ajukan_kenaikan_jatah'],
            'can_assign' => [],
        ],

    ],

];
