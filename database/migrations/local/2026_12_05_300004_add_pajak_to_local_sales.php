<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PPN dicatat per penjualan, bersama tarif yang berlaku saat penjualan dibuat. Dengan begitu perubahan tarif di
 * konfigurasi tidak mengubah penjualan yang sudah tercatat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('kopdes_local')->table('local_sales', function (Blueprint $table) {
            $table->decimal('tax', 15, 2)->default(0);
            $table->decimal('tax_persen', 5, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::connection('kopdes_local')->table('local_sales', function (Blueprint $table) {
            $table->dropColumn(['tax', 'tax_persen']);
        });
    }
};
