<?php

namespace App\Console\Commands;

use App\Services\KriptografiPaketService;
use App\Services\PenerapanPaketService;
use App\Services\RegionalDatabaseManager;
use App\Services\TransferPaketService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Mengimpor paket transfer di kantor pusat. Bundel kunci penerima dibuka dengan kata sandi di terminal,
 * lalu paket diimpor ke staging. Dengan opsi --terapkan, paket langsung diterapkan menjadi penjualan resmi.
 */
class PaketImporCommand extends Command
{
    protected $signature = 'kopdes:paket-impor
        {--organisasi= : Id organisasi unit asal paket}
        {--bundel= : Berkas bundel kunci penerima di perangkat ini}
        {--berkas= : Berkas paket yang akan diimpor}
        {--terapkan : Terapkan langsung setelah impor}';

    protected $description = 'Mengimpor paket transfer dari unit ke database regional';

    public function handle(TransferPaketService $transfer, KriptografiPaketService $kripto, RegionalDatabaseManager $regional, PenerapanPaketService $penerapan): int
    {
        $organisasi = (string) $this->option('organisasi');
        $bundelPath = (string) $this->option('bundel');
        $berkasPath = (string) $this->option('berkas');

        if (! is_file($bundelPath) || ! is_file($berkasPath)) {
            $this->error('Berkas bundel kunci atau paket tidak ditemukan.');

            return self::FAILURE;
        }

        $provinsi = DB::connection('kopdes_national')->table('organizations')->where('id', $organisasi)->value('province_code');

        if ($provinsi === null) {
            $this->error('Organisasi unit tidak ditemukan di database nasional.');

            return self::FAILURE;
        }

        try {
            $koneksi = $regional->connectionFor($provinsi);
        } catch (Throwable) {
            $this->error('Database regional tidak dapat dihubungi. Paket belum diimpor.');

            return self::FAILURE;
        }

        $unit = DB::connection($koneksi)->table('cooperative_units')->where('organization_id', $organisasi)->first(['id', 'cooperative_id']);
        $gudang = $unit === null ? null : DB::connection($koneksi)->table('warehouses')->where('cooperative_unit_id', $unit->id)->value('id');

        if ($unit === null || $gudang === null) {
            $this->error('Unit atau gudang unit belum terdaftar di database regional.');

            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi bundel kunci penerima');

        try {
            $kunciPenerima = $kripto->bukaKunci(trim((string) file_get_contents($bundelPath)), $sandi);
            $tanda = $transfer->impor($koneksi, $unit->cooperative_id, $unit->id, (string) file_get_contents($berkasPath), $kunciPenerima);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Tanda terima: paket {$tanda['id']} dengan {$tanda['jumlah_penjualan']} penjualan disimpan sebagai tertahan.");

        if ($this->option('terapkan')) {
            $hasil = $penerapan->terapkan($koneksi, $unit->cooperative_id, $unit->id, $gudang, $tanda['id']);
            $this->info("Penerapan: {$hasil['diterapkan']} diterapkan, {$hasil['tertahan']} masih tertahan.");
        }

        return self::SUCCESS;
    }
}
