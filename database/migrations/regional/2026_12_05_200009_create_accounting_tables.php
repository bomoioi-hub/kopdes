<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akuntansi berpasangan ganda di database regional.
 *
 * - accounts: bagan akun per koperasi.
 * - journal_entries dan journal_lines: jurnal. Setiap jurnal harus seimbang (total debit = total kredit).
 *   Jurnal tidak pernah diubah atau dihapus. Koreksi dilakukan dengan jurnal baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->string('code', 10);
            $table->string('name', 120);
            $table->enum('type', ['aset', 'kewajiban', 'modal', 'pendapatan', 'beban']);
            $table->timestamps();

            $table->unique(['cooperative_id', 'code']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->date('entry_date');
            $table->string('description', 255);
            $table->string('reference', 100)->nullable();
            $table->timestamps();

            $table->index(['cooperative_id', 'entry_date']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid('journal_entry_id');
            $table->uuid('account_id');
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->timestamps();

            $table->index('account_id');
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries');
            $table->foreign('account_id')->references('id')->on('accounts');
        });

        // Harga beli per satuan saat barang dijual. Dipakai untuk menghitung HPP, dan untuk membalik HPP saat retur.
        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 15, 2)->default(0)->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
