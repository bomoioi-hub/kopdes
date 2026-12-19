<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master produk, pemasok, dan gudang di database regional.
 *
 * Semua data di sini milik satu koperasi (cooperative_id). Dua koperasi tidak pernah
 * berbagi produk, pemasok, atau gudang, walaupun berada di provinsi yang sama.
 *
 * Stok belum dicatat di sini. Perubahan stok akan dibuat pada tahap inventori,
 * dan hanya boleh lewat catatan pergerakan stok.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->uuid('cooperative_id');
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['cooperative_id', 'name']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->unique(['cooperative_id', 'code']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('product_category_id')->references('id')->on('product_categories');
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->uuid('product_id');
            $table->string('name', 30);
            $table->unsignedInteger('conversion_to_base')->default(1);
            $table->boolean('is_base')->default(false);
            $table->timestamps();

            $table->unique(['product_id', 'name']);
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->uuid('cooperative_id');
            $table->uuid('product_id');
            $table->string('barcode', 64);
            $table->timestamps();

            $table->unique(['cooperative_id', 'barcode']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->uuid('product_id');
            $table->decimal('price', 15, 2);
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['product_id', 'effective_from']);
            $table->foreign('product_id')->references('id')->on('products');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->unique(['cooperative_id', 'name']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('cooperative_unit_id')->nullable();
            $table->string('name', 120);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('cooperative_unit_id')->references('id')->on('cooperative_units');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
