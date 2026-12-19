<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengadaan dan distribusi di database regional.
 *
 * - purchase_orders: pesanan pembelian ke pemasok. Barang yang datang masuk ke gudang koperasi induk.
 * - delivery_notes: surat jalan dari gudang koperasi induk ke gudang unit. Stok keluar saat surat jalan dibuat,
 *   dan masuk ke gudang unit saat unit menerima.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('supplier_id');
            $table->enum('status', ['dipesan', 'sebagian', 'diterima', 'dibatalkan'])->default('dipesan');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('supplier_id')->references('id')->on('suppliers');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('purchase_order_id');
            $table->uuid('product_id');
            $table->decimal('quantity_ordered', 15, 3);
            $table->decimal('quantity_received', 15, 3)->default(0);
            $table->decimal('unit_cost', 15, 2);
            $table->timestamps();

            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders');
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('from_warehouse_id');
            $table->uuid('to_warehouse_id');
            $table->enum('status', ['dikirim', 'diterima'])->default('dikirim');
            $table->unsignedBigInteger('shipped_by');
            $table->timestamp('shipped_at')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('from_warehouse_id')->references('id')->on('warehouses');
            $table->foreign('to_warehouse_id')->references('id')->on('warehouses');
        });

        Schema::create('delivery_note_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('delivery_note_id');
            $table->uuid('product_id');
            $table->uuid('batch_id')->nullable();
            $table->decimal('quantity', 15, 3);
            $table->uuid('received_batch_id')->nullable();
            $table->timestamps();

            $table->foreign('delivery_note_id')->references('id')->on('delivery_notes');
            $table->foreign('product_id')->references('id')->on('products');
            $table->foreign('batch_id')->references('id')->on('stock_batches');
            $table->foreign('received_batch_id')->references('id')->on('stock_batches');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_note_items');
        Schema::dropIfExists('delivery_notes');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
