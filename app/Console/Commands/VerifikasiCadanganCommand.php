<?php

namespace App\Console\Commands;

use App\Services\CadanganService;
use Illuminate\Console\Command;

/**
 * Memeriksa sebuah folder cadangan terhadap manifest-nya. Dijalankan sebelum pemulihan, supaya berkas yang
 * rusak atau terganti tidak ikut dipulihkan.
 */
class VerifikasiCadanganCommand extends Command
{
    protected $signature = 'kopdes:verifikasi-cadangan {folder : Folder cadangan yang akan diperiksa}';

    protected $description = 'Periksa keutuhan berkas cadangan terhadap manifest SHA-256';

    public function handle(CadanganService $cadangan): int
    {
        $masalah = $cadangan->verifikasi((string) $this->argument('folder'));

        if ($masalah === []) {
            $this->info('Cadangan utuh. Semua berkas cocok dengan manifest.');

            return self::SUCCESS;
        }

        foreach ($masalah as $pesan) {
            $this->error($pesan);
        }

        return self::FAILURE;
    }
}
