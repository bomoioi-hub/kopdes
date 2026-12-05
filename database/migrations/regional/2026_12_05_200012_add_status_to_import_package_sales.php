<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menandai penjualan di dalam paket yang sudah diterapkan ke data penjualan, serta alasan jika gagal.
 * Penjualan yang gagal tetap tertahan agar bisa dicoba lagi setelah masalahnya diselesaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_package_sales', function (Blueprint $table) {
            $table->enum('status', ['tertahan', 'diterapkan'])->default('tertahan');
            $table->text('sync_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('import_package_sales', function (Blueprint $table) {
            $table->dropColumn(['status', 'sync_error']);
        });
    }
};
