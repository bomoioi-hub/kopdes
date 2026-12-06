<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder utama aman dijalankan di server produksi. Hanya mengisi peran dan izin dari konfigurasi.
 * Tidak membuat akun uji. Akun admin nasional pertama dibuat dengan perintah kopdes:pasang-admin.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AccessSeeder::class);
    }
}
