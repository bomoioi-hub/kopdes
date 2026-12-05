<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metode pembayaran dicatat per penjualan offline. Penjualan transfer atau QRIS wajib menyebut penyedianya,
 * sama seperti aturan di pusat, supaya sinkronisasi bisa mengirim pembayaran yang sama persis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('kopdes_local')->table('local_sales', function (Blueprint $table) {
            $table->string('metode_bayar', 20)->default('tunai');
            $table->string('penyedia_bayar', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('kopdes_local')->table('local_sales', function (Blueprint $table) {
            $table->dropColumn(['metode_bayar', 'penyedia_bayar']);
        });
    }
};
