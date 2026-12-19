<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccessChecker;
use App\Services\KriptografiPaketService;
use App\Services\KunciManajerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Menerbitkan kunci manajer di server pusat. Pasangan kunci dibuat di sini, dibungkus dengan kata sandi, lalu ditulis
 * ke berkas yang langsung diserahkan lewat perangkat fisik. Kunci privat tidak pernah dikirim lewat jaringan ataupun
 * ditampilkan di peramban. Setelah pendaftaran dan bukti penyerahan tercatat, berkas di server harus dihapus.
 */
class KunciTerbitkanCommand extends Command
{
    protected $signature = 'kopdes:kunci-terbitkan
        {--pemberi= : Id akun pusat yang berwenang menerbitkan}
        {--target= : Id akun manajer penerima}
        {--organisasi= : Id organisasi manajer}
        {--berita= : Nomor berita acara penyerahan}
        {--keluaran= : Berkas bundel yang akan dibuat}
        {--tanggal= : Tanggal penyerahan (YYYY-MM-DD), default hari ini}
        {--catatan= : Catatan penyerahan, opsional}';

    protected $description = 'Menerbitkan kunci manajer di pusat dan menulis bundel untuk diserahkan lewat perangkat fisik';

    public function handle(KriptografiPaketService $kripto, KunciManajerService $kunci, AccessChecker $akses): int
    {
        $pemberi = User::on('kopdes_national')->find((int) $this->option('pemberi'));
        $target = (int) $this->option('target');
        $organisasi = (string) $this->option('organisasi');
        $berita = trim((string) $this->option('berita'));
        $keluaran = (string) $this->option('keluaran');
        $tanggal = (string) ($this->option('tanggal') ?: now()->toDateString());

        if ($pemberi === null || ! $akses->can($pemberi, 'peran.tetapkan', 'organization', $organisasi)) {
            $this->error('Akun pemberi tidak berwenang menerbitkan kunci untuk organisasi ini.');

            return self::FAILURE;
        }

        if ($berita === '' || $keluaran === '') {
            $this->error('Nomor berita acara dan lokasi berkas bundel wajib diisi.');

            return self::FAILURE;
        }

        if (file_exists($keluaran)) {
            $this->error('Berkas bundel sudah ada. Pilih lokasi lain agar bundel lama tidak tertimpa.');

            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi bundel kunci');
        $ulang = (string) $this->secret('Ulangi kata sandi bundel kunci');

        if ($sandi !== $ulang) {
            $this->error('Kedua kata sandi tidak sama.');

            return self::FAILURE;
        }

        try {
            $pasangan = $kripto->buatKunci();
            $bundel = $kripto->bungkusKunci($pasangan, $sandi);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        file_put_contents($keluaran, $bundel);

        try {
            DB::connection('kopdes_national')->transaction(function () use ($kunci, $pemberi, $target, $organisasi, $pasangan, $berita, $tanggal) {
                $kunci->daftarkan($target, $pasangan['sign_public'], $pasangan['box_public']);
                $kunci->catatPenyerahan($pemberi, $target, $organisasi, 'terbit', $berita, $tanggal, $this->option('catatan') ?: null);
            });
        } catch (Throwable $e) {
            @unlink($keluaran);
            $this->error('Kunci belum terdaftar dan bundel dihapus: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Bundel kunci ditulis di: {$keluaran}");
        $this->warn('Serahkan berkas ini lewat perangkat fisik, lalu hapus salinannya dari server.');

        return self::SUCCESS;
    }
}
