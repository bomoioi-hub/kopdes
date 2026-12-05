<?php

namespace App\Console\Commands;

use App\Services\LocalSyncService;
use App\Services\RegionalDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mengirim penjualan offline yang tertunda ke database regional, jika database regional bisa dihubungi.
 *
 * Jika belum bisa dihubungi, perintah hanya mencatat peringatan dan selesai tanpa galat, sehingga penjadwal
 * akan mencoba lagi pada jadwal berikutnya. Penjualan tetap aman di database lokal sampai terkirim.
 */
class SinkronTertundaCommand extends Command
{
    protected $signature = 'kopdes:sinkron-tertunda {organisasi : Id organisasi unit di node ini}';

    protected $description = 'Kirim penjualan offline yang tertunda ke database regional saat koneksi tersedia';

    public function handle(LocalSyncService $sinkron, RegionalDatabaseManager $regional): int
    {
        $organisasi = (string) $this->argument('organisasi');

        $provinsi = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('province_code');

        if ($provinsi === null) {
            $this->error('Organisasi unit tidak ditemukan di database nasional.');

            return self::FAILURE;
        }

        try {
            $koneksi = $regional->connectionFor($provinsi);
        } catch (Throwable $e) {
            $this->warn('Database regional belum bisa dihubungi. Penjualan tetap tertunda dan akan dicoba lagi.');

            return self::SUCCESS;
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->first(['id', 'cooperative_id']);
        $gudang = $unit === null ? null : DB::connection($koneksi)->table('warehouses')->where('cooperative_unit_id', $unit->id)->value('id');

        if ($unit === null || $gudang === null) {
            $this->error('Unit atau gudang unit belum terdaftar di database regional.');

            return self::FAILURE;
        }

        $hasil = $sinkron->kirimTertunda($koneksi, $unit->cooperative_id, $unit->id, $gudang);

        $this->info("Sinkronisasi selesai: {$hasil['terkirim']} terkirim, {$hasil['tertunda']} masih tertunda.");

        return self::SUCCESS;
    }
}
