<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Menyiapkan database nasional uji dengan skema yang bersih di setiap tes.
 *
 * Demi keamanan, tes hanya mau menghapus tabel jika nama database berakhiran "_test".
 * Dengan begitu, database produksi atau pengembangan tidak mungkin terhapus oleh tes.
 */
trait MenyiapkanDatabaseNasional
{
    protected function siapkanDatabaseNasional(): void
    {
        $nama = (string) config('database.connections.kopdes_national.database');

        if (! str_ends_with($nama, '_test')) {
            throw new RuntimeException("Tes hanya boleh berjalan di database uji (berakhiran _test), bukan: {$nama}");
        }

        DB::purge('kopdes_national');
        Schema::connection('kopdes_national')->dropAllTables();

        $this->artisan('migrate', [
            '--database' => 'kopdes_national',
            '--path' => 'database/migrations/national',
        ])->assertSuccessful();
    }

    /**
     * Kredensial database regional uji. Database ini berada di MySQL lokal yang sama.
     */
    protected function kredensialRegionalUji(): array
    {
        return [
            'driver' => 'mysql',
            'host' => config('database.connections.kopdes_national.host'),
            'port' => '3306',
            'database' => 'kopdes_regional_test',
            'username' => config('database.connections.kopdes_national.username'),
            'password' => config('database.connections.kopdes_national.password'),
        ];
    }
}
