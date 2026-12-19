<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventori, jatah stok unit, dan permintaan persetujuan di database regional.
 *
 * Prinsip:
 * - Saldo stok tidak disimpan langsung. Saldo selalu dihitung dari stock_movements,
 *   sehingga setiap angka bisa ditelusuri ke pergerakan asalnya.
 * - Jatah unit (stock_allocations) adalah batas penjualan unit saat offline.
 *   Batas tertinggi (ceiling_quantity) ditetapkan koperasi induk.
 * - Kenaikan jatah harus diajukan lalu disetujui atau ditolak (approval_requests).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('warehouse_id');
            $table->uuid('product_id');
            $table->decimal('quantity', 15, 3);
            $table->enum('movement_type', ['masuk', 'keluar', 'koreksi']);
            $table->string('reference', 100)->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'product_id']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::create('stock_allocations', function (Blueprint $table) {
            $table->id();
            $table->uuid('cooperative_id');
            $table->uuid('cooperative_unit_id');
            $table->uuid('product_id');
            $table->decimal('allocated_quantity', 15, 3)->default(0);
            $table->decimal('ceiling_quantity', 15, 3)->default(0);
            $table->timestamps();

            $table->unique(['cooperative_unit_id', 'product_id']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('cooperative_unit_id')->references('id')->on('cooperative_units');
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->string('type', 60);
            $table->json('payload');
            $table->enum('status', ['pending', 'disetujui', 'ditolak'])->default('pending');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('stock_allocations');
        Schema::dropIfExists('stock_movements');
    }
};
