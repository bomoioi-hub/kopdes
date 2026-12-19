<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Mengimpor daftar wilayah dari berkas CSV berisi dua kolom: kode dan nama. Tingkat wilayah ditentukan dari
 * jumlah digit kode: 2 untuk provinsi, 4 untuk kabupaten/kota, 6 untuk kecamatan, dan 10 untuk desa/kelurahan.
 * Titik pada kode dibuang, sehingga "12.01.01.2001" dan "1201012001" diperlakukan sama.
 *
 * Impor bisa diulang tanpa menggandakan data. Baris yang induknya belum ada dilewati dan dihitung.
 */
class ImporWilayahService
{
    private const TINGKAT = [
        2 => ['tabel' => 'provinces', 'kolomKode' => 'code', 'kolomInduk' => null],
        4 => ['tabel' => 'regencies', 'kolomKode' => 'code', 'kolomInduk' => 'province_code'],
        6 => ['tabel' => 'districts', 'kolomKode' => 'code', 'kolomInduk' => 'regency_code'],
        10 => ['tabel' => 'villages', 'kolomKode' => 'code', 'kolomInduk' => 'district_code'],
    ];

    /**
     * @return array{diimpor: int, dilewati: int}
     */
    public function impor(string $berkas): array
    {
        if (! is_readable($berkas)) {
            throw new InvalidArgumentException("Berkas tidak bisa dibaca: {$berkas}");
        }

        $baris = [];
        $handle = fopen($berkas, 'r');

        while (($kolom = fgetcsv($handle, 0, $this->pemisah($berkas))) !== false) {
            if (count($kolom) < 2) {
                continue;
            }

            $kode = preg_replace('/\D/', '', (string) $kolom[0]) ?? '';
            $nama = trim((string) $kolom[1]);

            if ($kode === '' || $nama === '' || ! array_key_exists(strlen($kode), self::TINGKAT)) {
                continue;
            }

            $baris[] = [$kode, $nama];
        }

        fclose($handle);

        // Provinsi dulu, lalu turun tingkat, supaya induk sudah ada saat anaknya diimpor.
        usort($baris, fn ($a, $b) => strlen($a[0]) <=> strlen($b[0]));

        $diimpor = 0;
        $dilewati = 0;
        $db = DB::connection('kopdes_national');

        $db->transaction(function () use ($db, $baris, &$diimpor, &$dilewati) {
            foreach ($baris as [$kode, $nama]) {
                $tingkat = self::TINGKAT[strlen($kode)];
                $kodeInduk = $this->kodeInduk($kode);

                if ($tingkat['kolomInduk'] !== null && ! $db->table($this->tabelInduk($kode))->where('code', $kodeInduk)->exists()) {
                    $dilewati++;

                    continue;
                }

                $data = ['name' => $nama, 'updated_at' => now()];

                if ($tingkat['kolomInduk'] !== null) {
                    $data[$tingkat['kolomInduk']] = $kodeInduk;
                }

                $sudahAda = $db->table($tingkat['tabel'])->where($tingkat['kolomKode'], $kode)->exists();

                if ($sudahAda) {
                    $db->table($tingkat['tabel'])->where($tingkat['kolomKode'], $kode)->update($data);
                } else {
                    $db->table($tingkat['tabel'])->insert([$tingkat['kolomKode'] => $kode] + $data + ['created_at' => now()]);
                }

                $diimpor++;
            }
        });

        return ['diimpor' => $diimpor, 'dilewati' => $dilewati];
    }

    private function kodeInduk(string $kode): string
    {
        return match (strlen($kode)) {
            4 => substr($kode, 0, 2),
            6 => substr($kode, 0, 4),
            10 => substr($kode, 0, 6),
            default => $kode,
        };
    }

    private function tabelInduk(string $kode): string
    {
        return match (strlen($kode)) {
            4 => 'provinces',
            6 => 'regencies',
            10 => 'districts',
            default => 'provinces',
        };
    }

    private function pemisah(string $berkas): string
    {
        $contoh = (string) file_get_contents($berkas, false, null, 0, 1024);

        return str_contains($contoh, ';') && ! str_contains($contoh, ',') ? ';' : ',';
    }
}
