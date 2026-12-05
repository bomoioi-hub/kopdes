<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch dengan tanggal kedaluwarsa, dan stok opname (penghitungan fisik) di database regional.
 *
 * Batch tidak menyimpan saldo sendiri. Saldo batch dihitung dari stock_movements yang menunjuk batch itu.
 * Opname menyimpan hasil hitungan fisik. Selisihnya dicatat sebagai pergerakan koreksi, sehingga jejaknya tetap utuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('warehouse_id');
            $table->uuid('product_id');
            $table->string('batch_code', 60);
            $table->date('expiry_date')->nullable();
            $table->timestamps();

            $table->unique(['warehouse_id', 'product_id', 'batch_code']);
            $table->index(['warehouse_id', 'product_id', 'expiry_date']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->uuid('batch_id')->nullable()->after('product_id');
            $table->foreign('batch_id')->references('id')->on('stock_batches');
        });

        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('warehouse_id');
            $table->enum('status', ['draft', 'selesai'])->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('finalized_by')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('stock_opname_id');
            $table->uuid('product_id');
            $table->uuid('batch_id')->nullable();
            $table->decimal('system_quantity', 15, 3)->default(0);
            $table->decimal('counted_quantity', 15, 3)->nullable();
            $table->decimal('difference', 15, 3)->nullable();
            $table->timestamps();

            $table->foreign('stock_opname_id')->references('id')->on('stock_opnames');
            $table->foreign('product_id')->references('id')->on('products');
            $table->foreign('batch_id')->references('id')->on('stock_batches');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['batch_id']);
            $table->dropColumn('batch_id');
        });

        Schema::dropIfExists('stock_batches');
    }
};
