<?php

namespace App\Console\Commands;

use App\Services\RegionalDatabaseManager;
use App\Services\RekonsiliasiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menampilkan selisih antara penjualan lokal unit ini dan database regional. Perintah ini hanya membaca.
 * Jika database regional belum bisa dihubungi, perintah berhenti dengan pesan, tanpa mengubah apa pun.
 */
class RekonsiliasiCommand extends Command
{
    protected $signature = 'kopdes:rekonsiliasi {organisasi : Id organisasi unit di node ini}';

    protected $description = 'Bandingkan penjualan offline unit dengan database regional dan tampilkan selisihnya';

    public function handle(RekonsiliasiService $rekonsiliasi, RegionalDatabaseManager $regional): int
    {
        $organisasi = (string) $this->argument('organisasi');

        $provinsi = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('province_code');

        if ($provinsi === null) {
            $this->error('Organisasi unit tidak ditemukan di database nasional.');

            return self::FAILURE;
        }

        try {
            $koneksi = $regional->connectionFor($provinsi);
        } catch (Throwable) {
            $this->warn('Database regional belum bisa dihubungi. Rekonsiliasi dilewati; jalankan lagi saat koneksi tersedia.');

            return self::SUCCESS;
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->value('id');

        if ($unit === null) {
            $this->error('Unit belum terdaftar di database regional.');

            return self::FAILURE;
        }

        $hasil = $rekonsiliasi->bandingkan($koneksi, $unit);

        foreach ($hasil['ringkasan'] as $label => $jumlah) {
            $this->line(str_pad($label, 18).': '.$jumlah);
        }

        foreach ($hasil['selisih'] as $jenis => $daftar) {
            foreach ($daftar as $item) {
                $this->line("[{$jenis}] kunci {$item['kunci']}".(isset($item['alasan']) && $item['alasan'] ? " — {$item['alasan']}" : ''));
            }
        }

        $bermasalah = $hasil['ringkasan']['total_berbeda'] + $hasil['ringkasan']['hilang_di_pusat'] + $hasil['ringkasan']['hanya_di_pusat'];

        if ($bermasalah > 0) {
            $this->warn('Ada selisih yang perlu ditinjau. Penjualan yang belum terkirim tidak dihitung sebagai masalah.');
        } else {
            $this->info('Tidak ada selisih yang perlu ditinjau.');
        }

        return self::SUCCESS;
    }
}
