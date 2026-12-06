<?php

namespace App\Console\Commands;

use App\Services\CadanganService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Membuat cadangan seluruh database KOPDES, lalu menghapus cadangan yang sudah melewati masa simpan.
 * Dijadwalkan harian di server. Jika salah satu database gagal, cadangan itu dibatalkan seluruhnya.
 */
class CadanganCommand extends Command
{
    protected $signature = 'kopdes:cadangan {--simpan= : Jumlah hari cadangan disimpan, default dari konfigurasi}';

    protected $description = 'Buat cadangan seluruh database KOPDES dan bersihkan cadangan yang sudah kedaluwarsa';

    public function handle(CadanganService $cadangan): int
    {
        $folder = (string) config('kopdes.cadangan.folder');
        $simpan = (int) ($this->option('simpan') ?? config('kopdes.cadangan.simpan_hari'));

        try {
            $hasil = $cadangan->buat($folder);
        } catch (Throwable $e) {
            $this->error('Cadangan dibatalkan: '.$e->getMessage());

            return self::FAILURE;
        }

        $masalah = $cadangan->verifikasi($hasil['folder']);

        if ($masalah !== []) {
            $this->error('Cadangan dibuat tetapi gagal verifikasi: '.implode(' ', $masalah));

            return self::FAILURE;
        }

        $this->info('Cadangan tersimpan di '.$hasil['folder'].' ('.count($hasil['berkas']).' berkas, terverifikasi).');

        $dihapus = $cadangan->bersihkan($folder, $simpan, now());

        if ($dihapus !== []) {
            $this->line('Cadangan kedaluwarsa dihapus: '.implode(', ', $dihapus));
        }

        return self::SUCCESS;
    }
}
