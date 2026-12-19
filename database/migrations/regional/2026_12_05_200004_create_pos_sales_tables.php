<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transaksi penjualan (POS) di database regional.
 *
 * Prinsip:
 * - Transaksi yang sudah tercatat tidak dihapus. Koreksi dilakukan lewat status atau transaksi baru.
 * - kunci_idempotensi unik per koperasi, sehingga kiriman ulang dari kasir tidak membuat penjualan ganda.
 * - Penyedia pembayaran (transfer dan QRIS) disimpan pada setiap pembayaran, sesuai keputusan
 *   bahwa QRIS bersifat umum dan tidak terikat satu penyedia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('cooperative_unit_id');
            $table->unsignedBigInteger('cashier_user_id');
            $table->string('idempotency_key', 64);
            $table->decimal('subtotal', 15, 2);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('tax', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->enum('status', ['selesai'])->default('selesai');
            $table->timestamps();

            $table->unique(['cooperative_id', 'idempotency_key']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('cooperative_unit_id')->references('id')->on('cooperative_units');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('sale_id');
            $table->uuid('product_id');
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();

            $table->foreign('sale_id')->references('id')->on('sales');
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('sale_id');
            $table->enum('method', ['tunai', 'transfer', 'qris']);
            $table->decimal('amount', 15, 2);
            $table->string('provider', 60)->nullable();
            $table->string('reference', 100)->nullable();
            $table->timestamps();

            $table->foreign('sale_id')->references('id')->on('sales');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
