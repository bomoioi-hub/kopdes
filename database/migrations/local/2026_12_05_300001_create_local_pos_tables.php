<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema database lokal (SQLite) di komputer unit, dipakai saat offline.
 *
 * - local_products: salinan produk aktif beserta harga jual dan HPP dari database regional.
 * - local_allocations: jatah unit per produk. Sisa jatah = allocated_quantity - sold_since_sync.
 *   sold_since_sync bertambah setiap penjualan lokal dan baru direset oleh proses sinkronisasi.
 * - local_sales dan local_sale_items: penjualan yang dicatat saat offline. synced_at kosong berarti belum dikirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_products', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->string('synced_from', 40)->nullable();
        });

        Schema::create('local_allocations', function (Blueprint $table) {
            $table->string('product_id', 36)->primary();
            $table->decimal('allocated_quantity', 15, 3)->default(0);
            $table->decimal('sold_since_sync', 15, 3)->default(0);
        });

        Schema::create('local_sales', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('idempotency_key', 64)->unique();
            $table->unsignedBigInteger('cashier_user_id');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('paid', 15, 2);
            $table->decimal('change_amount', 15, 2);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('local_sale_items', function (Blueprint $table) {
            $table->id();
            $table->string('sale_id', 36);
            $table->string('product_id', 36);
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('unit_cost', 15, 2);
            $table->decimal('line_total', 15, 2);

            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_sale_items');
        Schema::dropIfExists('local_sales');
        Schema::dropIfExists('local_allocations');
        Schema::dropIfExists('local_products');
    }
};
