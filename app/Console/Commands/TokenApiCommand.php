<?php

namespace App\Console\Commands;

use App\Services\ApiTokenService;
use Illuminate\Console\Command;

/**
 * Menerbitkan atau mencabut token API. Dijalankan oleh admin nasional di server, bukan lewat layar web,
 * sehingga token asli tidak pernah tampil di peramban.
 */
class TokenApiCommand extends Command
{
    protected $signature = 'kopdes:token-api {aksi : terbitkan atau cabut} {user : Id akun pengurus} {--nama= : Nama aplikasi untuk token} {--oleh= : Id akun admin yang menjalankan perintah, dicatat di jejak audit}';

    protected $description = 'Menerbitkan atau mencabut token API untuk aplikasi terhubung';

    public function handle(ApiTokenService $token): int
    {
        $userId = (int) $this->argument('user');
        $pelakuId = $this->option('oleh') !== null ? (int) $this->option('oleh') : null;

        if ($this->argument('aksi') === 'cabut') {
            $jumlah = $token->cabutSemua($userId, $pelakuId);
            $this->info("{$jumlah} token dicabut untuk akun {$userId}.");

            return self::SUCCESS;
        }

        if ($this->argument('aksi') !== 'terbitkan') {
            $this->error('Aksi harus terbitkan atau cabut.');

            return self::FAILURE;
        }

        $nama = (string) ($this->option('nama') ?: 'Aplikasi terhubung');
        $hasil = $token->terbitkan($userId, $nama, $pelakuId);

        $this->line('Token (simpan sekarang, tidak akan ditampilkan lagi):');
        $this->line($hasil);
        $this->info('Berlaku '.ApiTokenService::MASA_BERLAKU_HARI.' hari.');

        return self::SUCCESS;
    }
}
