<?php

namespace App\Console\Commands;

use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
use App\Services\TransferPaketService;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Membuat paket transfer terenkripsi di perangkat unit. Bundel kunci pengirim dibaca dari berkas di perangkat
 * dan dibuka dengan kata sandi yang diketik langsung di terminal. Kunci tidak pernah dikirim ke server.
 */
class PaketEksporCommand extends Command
{
    protected $signature = 'kopdes:paket-ekspor
        {--koperasi= : Id koperasi induk}
        {--unit= : Id unit}
        {--pengirim= : Id akun manajer pengirim}
        {--penerima= : Id akun manajer penerima di pusat}
        {--bundel= : Berkas bundel kunci pengirim di perangkat ini}
        {--keluaran= : Berkas paket yang akan dibuat}';

    protected $description = 'Membuat paket transfer terenkripsi dari penjualan offline unit';

    public function handle(TransferPaketService $transfer, KriptografiPaketService $kripto, KunciManajerService $kunci): int
    {
        $bundel = $this->bacaBerkas((string) $this->option('bundel'));

        if ($bundel === null) {
            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi bundel kunci pengirim');

        try {
            $kunciPengirim = $kripto->bukaKunci($bundel, $sandi);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $kunciPenerima = $kunci->ambil((int) $this->option('penerima'));

        if ($kunciPenerima === null) {
            $this->error('Penerima tidak memiliki kunci aktif yang terdaftar.');

            return self::FAILURE;
        }

        try {
            $paket = $transfer->ekspor(
                (string) $this->option('koperasi'),
                (string) $this->option('unit'),
                (int) $this->option('pengirim'),
                $kunciPengirim['sign_secret'],
                $kunciPenerima['box_public']
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        file_put_contents((string) $this->option('keluaran'), $paket);

        $this->info('Paket transfer dibuat di: '.$this->option('keluaran'));

        return self::SUCCESS;
    }

    private function bacaBerkas(string $path): ?string
    {
        if ($path === '' || ! is_file($path)) {
            $this->error('Berkas bundel kunci tidak ditemukan.');

            return null;
        }

        return trim((string) file_get_contents($path));
    }
}
