<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Laporan agregat nasional dan regional, dibaca dari database regional yang terdaftar.
 *
 * Aturan:
 * - Laporan nasional butuh izin laporan.nasional.lihat. Laporan regional butuh izin laporan.regional.lihat
 *   di provinsi tersebut.
 * - Laporan hanya berisi angka agregat. Nama anggota, nomor anggota, dan rincian transaksi tidak ditampilkan.
 * - Provinsi yang database regionalnya tidak bisa dihubungi ditandai, tidak menggagalkan seluruh laporan.
 * - Penjualan bersih = total penjualan dikurangi total retur dan pembatalan.
 */
class AnalitikService
{
    public function __construct(private AccessChecker $access, private RegionalDatabaseManager $regional)
    {
    }

    /**
     * @return array{total: array<string, float|int>, per_provinsi: array<int, array<string, mixed>>}
     */
    public function nasional(User $pengguna): array
    {
        if (! $this->access->can($pengguna, 'laporan.nasional.lihat', 'national')) {
            throw new AuthorizationException('Akun ini tidak memiliki izin melihat laporan nasional.');
        }

        $provinsi = DB::connection('kopdes_national')
            ->table('regional_databases')
            ->where('status', 'aktif')
            ->orderBy('province_code')
            ->pluck('province_code')
            ->unique()
            ->values()
            ->all();

        $perProvinsi = [];

        foreach ($provinsi as $kode) {
            try {
                $koneksi = $this->regional->connectionFor($kode);
                $perProvinsi[] = ['provinsi' => $kode, 'status' => 'tersedia'] + $this->ringkasan($koneksi);
            } catch (Throwable $e) {
                Log::warning("Laporan nasional: database regional {$kode} tidak dapat dibaca.", ['error' => $e->getMessage()]);
                $perProvinsi[] = ['provinsi' => $kode, 'status' => 'tidak_dapat_dihubungi'];
            }
        }

        $total = ['koperasi' => 0, 'unit' => 0, 'anggota_aktif' => 0, 'penjualan_bersih' => 0.0, 'simpanan' => 0.0];

        foreach ($perProvinsi as $p) {
            if ($p['status'] !== 'tersedia') {
                continue;
            }

            foreach (array_keys($total) as $k) {
                $total[$k] += $p[$k];
            }
        }

        return ['total' => $total, 'per_provinsi' => $perProvinsi];
    }

    /**
     * @return array{provinsi: string, koperasi: array<int, array<string, mixed>>, total: array<string, float|int>}
     */
    public function regional(User $pengguna, string $kodeProvinsi): array
    {
        if (! $this->access->can($pengguna, 'laporan.regional.lihat', 'regional', $kodeProvinsi)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin melihat laporan regional provinsi tersebut.');
        }

        $koneksi = $this->regional->connectionFor($kodeProvinsi);

        $koperasi = DB::connection($koneksi)->table('cooperatives as k')
            ->where('k.status', 'aktif')
            ->orderBy('k.name')
            ->get()
            ->map(function ($k) use ($koneksi) {
                return [
                    'nama' => $k->name,
                    'unit' => (int) DB::connection($koneksi)->table('cooperative_units')->where('cooperative_id', $k->id)->count(),
                    'anggota_aktif' => (int) DB::connection($koneksi)->table('members')->where('cooperative_id', $k->id)->where('status', 'aktif')->count(),
                    'penjualan_bersih' => $this->penjualanBersih($koneksi, $k->id),
                    'simpanan' => $this->simpanan($koneksi, $k->id),
                ];
            })
            ->all();

        return [
            'provinsi' => $kodeProvinsi,
            'koperasi' => $koperasi,
            'total' => $this->ringkasan($koneksi),
        ];
    }

    /**
     * Koperasi yang sudah memiliki koordinat, untuk peta persebaran. Hanya berisi nama dan jumlah agregat,
     * tanpa data anggota. Koperasi tanpa koordinat dihitung terpisah agar pengelola tahu ada yang belum dipetakan.
     *
     * @return array{provinsi: string, koperasi: array<int, array<string, mixed>>, tanpa_koordinat: int}
     */
    public function peta(User $pengguna, string $kodeProvinsi): array
    {
        if (! $this->access->can($pengguna, 'laporan.regional.lihat', 'regional', $kodeProvinsi)) {
            throw new AuthorizationException('Akun ini tidak memiliki izin melihat peta provinsi tersebut.');
        }

        $koneksi = $this->regional->connectionFor($kodeProvinsi);
        $db = DB::connection($koneksi);

        $koperasi = $db->table('cooperatives')->where('status', 'aktif')->orderBy('name')->get(['id', 'name', 'latitude', 'longitude']);

        $berkoordinat = $koperasi
            ->filter(fn ($k) => $k->latitude !== null && $k->longitude !== null)
            ->map(fn ($k) => [
                'nama' => $k->name,
                'lintang' => (float) $k->latitude,
                'bujur' => (float) $k->longitude,
                'unit' => (int) $db->table('cooperative_units')->where('cooperative_id', $k->id)->count(),
                'anggota_aktif' => (int) $db->table('members')->where('cooperative_id', $k->id)->where('status', 'aktif')->count(),
            ])
            ->values()
            ->all();

        return [
            'provinsi' => $kodeProvinsi,
            'koperasi' => $berkoordinat,
            'tanpa_koordinat' => $koperasi->count() - count($berkoordinat),
        ];
    }

    /**
     * @return array{koperasi: int, unit: int, anggota_aktif: int, penjualan_bersih: float, simpanan: float}
     */
    private function ringkasan(string $koneksi): array
    {
        $db = DB::connection($koneksi);

        return [
            'koperasi' => (int) $db->table('cooperatives')->where('status', 'aktif')->count(),
            'unit' => (int) $db->table('cooperative_units')->count(),
            'anggota_aktif' => (int) $db->table('members')->where('status', 'aktif')->count(),
            'penjualan_bersih' => $this->penjualanBersih($koneksi, null),
            'simpanan' => $this->simpanan($koneksi, null),
        ];
    }

    private function penjualanBersih(string $koneksi, ?string $koperasiId): float
    {
        $db = DB::connection($koneksi);

        $penjualan = $db->table('sales');
        $retur = $db->table('sale_returns');

        if ($koperasiId !== null) {
            $penjualan->where('cooperative_id', $koperasiId);
            $retur->where('cooperative_id', $koperasiId);
        }

        return round((float) $penjualan->sum('total') - (float) $retur->sum('total_refund'), 2);
    }

    private function simpanan(string $koneksi, ?string $koperasiId): float
    {
        $query = DB::connection($koneksi)->table('savings_transactions');

        if ($koperasiId !== null) {
            $query->where('cooperative_id', $koperasiId);
        }

        return round((float) $query->sum('amount'), 2);
    }
}
