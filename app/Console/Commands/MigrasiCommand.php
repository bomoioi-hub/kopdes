<?php

namespace App\Console\Commands;

use App\Services\RegionalDatabaseManager;
use Database\Seeders\AccessSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menjalankan migrasi ke semua database: framework, nasional, dan setiap regional yang terdaftar. Dengan
 * --lokal, database SQLite lokal juga dimigrasi, dan perintah ini dijalankan di komputer unit.
 */
class MigrasiCommand extends Command
{
    protected $signature = 'kopdes:migrasi {--lokal : Migrasikan juga database lokal SQLite di komputer unit}';

    protected $description = 'Jalankan migrasi ke database framework, nasional, regional, dan (opsional) lokal';

    public function handle(RegionalDatabaseManager $regional): int
    {
        $gagal = 0;

        $this->line('Database framework');
        $gagal += $this->call('migrate', ['--force' => true]) === self::SUCCESS ? 0 : 1;

        $this->line('Database nasional');
        $gagal += $this->call('migrate', ['--database' => 'kopdes_national', '--path' => 'database/migrations/national', '--force' => true]) === self::SUCCESS ? 0 : 1;
        (new AccessSeeder)->run();

        $daftar = DB::connection('kopdes_national')->table('regional_databases')
            ->where('status', '!=', 'nonaktif')->orderBy('id')->get(['province_code', 'connection_name']);

        foreach ($daftar as $r) {
            $this->line("Database regional {$r->connection_name}");

            try {
                $koneksi = $regional->connectionFor($r->province_code);
            } catch (Throwable $e) {
                $this->warn('Dilewati, koneksi tidak bisa dibuka: '.$e->getMessage());
                $gagal++;

                continue;
            }

            $gagal += $this->call('migrate', ['--database' => $koneksi, '--path' => 'database/migrations/regional', '--force' => true]) === self::SUCCESS ? 0 : 1;
        }

        if ($this->option('lokal')) {
            $this->line('Database lokal');
            $gagal += $this->call('migrate', ['--database' => 'kopdes_local', '--path' => 'database/migrations/local', '--force' => true]) === self::SUCCESS ? 0 : 1;
        }

        if ($gagal > 0) {
            $this->error("Migrasi selesai dengan {$gagal} kegagalan. Periksa pesan di atas.");

            return self::FAILURE;
        }

        $this->info('Semua migrasi selesai.');

        return self::SUCCESS;
    }
}
