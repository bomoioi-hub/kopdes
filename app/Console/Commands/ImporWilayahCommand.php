<?php

namespace App\Console\Commands;

use App\Services\ImporWilayahService;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Mengimpor daftar wilayah (provinsi sampai desa) dari berkas CSV kode dan nama yang disiapkan admin.
 */
class ImporWilayahCommand extends Command
{
    protected $signature = 'kopdes:impor-wilayah {berkas : Berkas CSV berisi kolom kode dan nama}';

    protected $description = 'Impor data wilayah provinsi sampai desa dari berkas CSV';

    public function handle(ImporWilayahService $impor): int
    {
        try {
            $hasil = $impor->impor((string) $this->argument('berkas'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Impor wilayah selesai: {$hasil['diimpor']} baris dimasukkan atau diperbarui.");

        if ($hasil['dilewati'] > 0) {
            $this->warn("{$hasil['dilewati']} baris dilewati karena wilayah induknya belum ada di berkas. Impor ulang dengan induk yang lengkap.");
        }

        return self::SUCCESS;
    }
}
