<?php

namespace App\Console\Commands;

use App\Services\KunciManajerService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Menampilkan kunci manajer yang sudah jatuh tempo atau akan jatuh tempo dalam masa peringatan. Perintah ini hanya
 * membaca data dan tidak mencabut kunci apa pun.
 */
class KunciJatuhTempoCommand extends Command
{
    protected $signature = 'kopdes:kunci-jatuh-tempo {--tanggal= : Tanggal acuan (YYYY-MM-DD), default hari ini}';

    protected $description = 'Menampilkan kunci manajer yang jatuh tempo atau akan jatuh tempo';

    public function handle(KunciManajerService $kunci): int
    {
        $acuan = $this->option('tanggal') ? Carbon::parse((string) $this->option('tanggal'))->startOfDay() : now();
        $daftar = $kunci->kunciPerluPerhatian($acuan);

        if ($daftar === []) {
            $this->info('Tidak ada kunci yang jatuh tempo atau mendekati jatuh tempo.');

            return self::SUCCESS;
        }

        $this->table(
            ['Organisasi', 'Manajer', 'Jatuh tempo', 'Sisa hari', 'Status'],
            array_map(fn ($k) => [$k['organisasi'], $k['nama'], $k['jatuh_tempo'], $k['hari_tersisa'], $k['status']], $daftar)
        );

        return self::SUCCESS;
    }
}
