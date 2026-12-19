<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Impor paket transfer dari unit (flashdisk) ke database regional.
 *
 * - import_packages: satu baris per paket yang sudah diterima. Id paket unik, sehingga paket yang sama
 *   tidak bisa diimpor dua kali.
 * - import_package_sales: penjualan di dalam paket, disimpan sebagai tertahan sampai diterapkan.
 *   Penerapan ke tabel penjualan dilakukan pada langkah berikutnya, bukan di tahap impor ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('cooperative_unit_id');
            $table->string('checksum', 64);
            $table->unsignedInteger('jumlah_penjualan');
            $table->enum('status', ['tertahan', 'diterapkan'])->default('tertahan');
            $table->timestamp('diterima_at');

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('cooperative_unit_id')->references('id')->on('cooperative_units');
        });

        Schema::create('import_package_sales', function (Blueprint $table) {
            $table->id();
            $table->uuid('package_id');
            $table->string('idempotency_key', 64);
            $table->json('payload');

            $table->unique(['package_id', 'idempotency_key']);
            $table->foreign('package_id')->references('id')->on('import_packages');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_package_sales');
        Schema::dropIfExists('import_packages');
    }
};
