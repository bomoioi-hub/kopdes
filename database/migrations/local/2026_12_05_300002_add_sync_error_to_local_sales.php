<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan alasan penjualan offline yang gagal dikirim ke database regional, misalnya karena harga sudah berubah
 * atau stok pusat tidak mencukupi. Penjualan seperti itu tetap tertunda sampai ditinjau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('local_sales', function (Blueprint $table) {
            $table->text('sync_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('local_sales', function (Blueprint $table) {
            $table->dropColumn('sync_error');
        });
    }
};
