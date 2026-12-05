<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu transaksi asli. Penjualan offline bisa masuk ke pusat berhari-hari setelah terjadi, sehingga created_at
 * (waktu masuk ke database) tidak bisa dipakai untuk menentukan periode penjualan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('waktu_transaksi')->nullable()->after('status');
            $table->index(['cooperative_unit_id', 'waktu_transaksi']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['cooperative_unit_id', 'waktu_transaksi']);
            $table->dropColumn('waktu_transaksi');
        });
    }
};
