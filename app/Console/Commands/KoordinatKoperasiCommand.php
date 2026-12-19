<?php

namespace App\Console\Commands;

use App\Services\RegionalCooperativeService;
use App\Services\RegionalDatabaseManager;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

/**
 * Mengisi koordinat lokasi koperasi untuk peta persebaran. Dijalankan oleh admin di server, sama seperti
 * perintah administrasi lainnya.
 */
class KoordinatKoperasiCommand extends Command
{
    protected $signature = 'kopdes:koordinat-koperasi
        {provinsi : Kode provinsi tempat koperasi berada}
        {koperasi : Id koperasi}
        {lintang : Lintang dalam derajat desimal, misalnya 3.5952}
        {bujur : Bujur dalam derajat desimal, misalnya 98.6722}';

    protected $description = 'Isi koordinat lokasi koperasi untuk peta persebaran';

    public function handle(RegionalCooperativeService $koperasi, RegionalDatabaseManager $regional): int
    {
        try {
            $koneksi = $regional->connectionFor((string) $this->argument('provinsi'));
        } catch (Throwable) {
            $this->error('Database regional provinsi ini belum bisa dihubungi.');

            return self::FAILURE;
        }

        try {
            $koperasi->tetapkanKoordinat($koneksi, (string) $this->argument('koperasi'), (float) $this->argument('lintang'), (float) $this->argument('bujur'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Koordinat koperasi berhasil disimpan.');

        return self::SUCCESS;
    }
}
