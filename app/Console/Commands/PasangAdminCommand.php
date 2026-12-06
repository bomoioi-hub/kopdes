<?php

namespace App\Console\Commands;

use App\Services\AuditService;
use App\Services\KebijakanSandiService;
use Database\Seeders\AccessSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Membuat admin nasional pertama. Perintah ini hanya bisa dijalankan selama belum ada admin nasional, supaya
 * tidak bisa dipakai untuk membuat akun berkuasa tambahan di belakang layar.
 */
class PasangAdminCommand extends Command
{
    protected $signature = 'kopdes:pasang-admin {email : Email admin nasional pertama} {nama : Nama lengkap}';

    protected $description = 'Buat admin nasional pertama. Hanya bisa dijalankan jika belum ada admin nasional';

    public function handle(KebijakanSandiService $kebijakan, AuditService $audit): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $nama = trim((string) $this->argument('nama'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Format email tidak valid.');

            return self::FAILURE;
        }

        $db = DB::connection('kopdes_national');

        $peranId = $db->table('roles')->where('name', 'admin_nasional')->value('id');

        if ($peranId === null) {
            (new AccessSeeder)->run();
            $peranId = $db->table('roles')->where('name', 'admin_nasional')->value('id');
        }

        $sudahAda = $db->table('user_roles')->where('role_id', $peranId)->where('scope_type', 'national')->exists();

        if ($sudahAda) {
            $this->error('Admin nasional sudah ada. Tambahan admin dibuat lewat menu peran oleh admin nasional yang sudah ada.');

            return self::FAILURE;
        }

        if ($db->table('users')->where('email', $email)->exists()) {
            $this->error('Email ini sudah terdaftar.');

            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi');

        if ($sandi !== (string) $this->secret('Ulangi kata sandi')) {
            $this->error('Kedua kata sandi tidak sama.');

            return self::FAILURE;
        }

        $masalah = $kebijakan->masalah($sandi, $email);

        if ($masalah !== []) {
            foreach ($masalah as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        $userId = $db->transaction(function () use ($db, $email, $nama, $sandi, $peranId) {
            $id = $db->table('users')->insertGetId([
                'name' => $nama,
                'email' => $email,
                'password' => Hash::make($sandi),
                'status' => 'aktif',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $db->table('user_roles')->insert([
                'user_id' => $id,
                'role_id' => $peranId,
                'scope_type' => 'national',
                'scope_code' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });

        $audit->catat(null, 'admin_pertama.pasang', 'user', (string) $userId, ['email' => $email]);

        $this->info("Admin nasional {$email} berhasil dibuat. Simpan kata sandinya di tempat yang aman.");

        return self::SUCCESS;
    }
}
