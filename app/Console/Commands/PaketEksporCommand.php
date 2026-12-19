<?php

namespace App\Console\Commands;

use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
use App\Services\TransferPaketService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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

        $tandaTerima = $this->buatTandaTerima($paket, (int) $this->option('pengirim'), (int) $this->option('penerima'), (string) $this->option('koperasi'), (string) $this->option('unit'));

        $this->info('Paket transfer dibuat di: '.$this->option('keluaran'));
        $this->info('Tanda terima cetak: '.$tandaTerima);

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

    /**
     * Membuat tanda terima ekspor dalam bentuk HTML cetak di samping berkas paket. Ringkasan dihitung dari penjualan
     * offline yang belum terkirim, yaitu himpunan yang sama dengan yang dibungkus ke dalam paket.
     */
    private function buatTandaTerima(string $paket, int $pengirimId, int $penerimaId, string $koperasi, string $unit): string
    {
        $envelope = json_decode($paket, true) ?: [];

        $ringkasan = DB::connection('kopdes_local')->table('local_sales')
            ->whereNull('synced_at')
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(total), 0) as total')
            ->first();

        $html = view('paket.tanda-terima-ekspor', [
            'id' => (string) ($envelope['id'] ?? '-'),
            'unit' => $unit,
            'pengirim' => User::on('kopdes_national')->find($pengirimId)?->name,
            'penerima' => User::on('kopdes_national')->find($penerimaId)?->name,
            'waktu' => now()->format('d-m-Y H:i'),
            'jumlah' => (int) $ringkasan->jumlah,
            'total' => (float) $ringkasan->total,
            'checksum' => hash('sha256', $paket),
            'berkas' => (string) $this->option('keluaran'),
        ])->render();

        $path = preg_replace('/\.[^.\/]+$/', '', (string) $this->option('keluaran')).'.tanda-terima.html';
        file_put_contents($path, $html);

        return $path;
    }
}
