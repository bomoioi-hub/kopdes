<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditService;
use App\Services\KebijakanSandiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengatur kata sandi akun dari terminal di server. Kata sandi tidak pernah ditulis di argumen perintah,
 * sehingga tidak tercatat di riwayat shell. Setiap pengaturan dicatat di audit_log tanpa kata sandinya.
 */
class AturSandiCommand extends Command
{
    protected $signature = 'kopdes:atur-sandi {email : Email akun yang kata sandinya diatur}';

    protected $description = 'Atur kata sandi akun dengan memenuhi kebijakan kata sandi KOPDES';

    public function handle(KebijakanSandiService $kebijakan, AuditService $audit): int
    {
        $email = (string) $this->argument('email');

        $akun = DB::connection('kopdes_national')->table('users')->where('email', $email)->first(['id', 'email']);

        if ($akun === null) {
            $this->error('Akun dengan email tersebut tidak ditemukan.');

            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi baru');
        $ulang = (string) $this->secret('Ulangi kata sandi baru');

        if ($sandi !== $ulang) {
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

        User::on('kopdes_national')->whereKey($akun->id)->first()->forceFill(['password' => $sandi])->save();

        $audit->catat(null, 'kata_sandi.atur', 'user', (string) $akun->id);

        $this->info('Kata sandi berhasil diatur.');

        return self::SUCCESS;
    }
}
