<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembatalan dan retur penjualan.
 *
 * Penjualan yang sudah tercatat tidak pernah dihapus. Pembatalan dan retur dicatat sebagai
 * baris baru di sale_returns, sehingga setiap koreksi punya jejak siapa, kapan, dan mengapa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->uuid('warehouse_id')->nullable()->after('cooperative_unit_id');
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->enum('status', ['selesai', 'retur_sebagian', 'dibatalkan'])->default('selesai')->change();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('sale_id');
            $table->enum('type', ['pembatalan', 'retur']);
            $table->string('reason', 255);
            $table->unsignedBigInteger('processed_by');
            $table->decimal('total_refund', 15, 2);
            $table->timestamps();

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('sale_id')->references('id')->on('sales');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('sale_return_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->decimal('quantity', 15, 3);
            $table->decimal('refund_amount', 15, 2);
            $table->timestamps();

            $table->foreign('sale_return_id')->references('id')->on('sale_returns');
            $table->foreign('sale_item_id')->references('id')->on('sale_items');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['warehouse_id']);
            $table->dropColumn('warehouse_id');
        });
    }
};
