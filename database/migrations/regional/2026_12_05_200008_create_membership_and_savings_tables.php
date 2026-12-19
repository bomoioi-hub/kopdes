<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data anggota dan buku besar simpanan di database regional.
 *
 * - members: anggota terdaftar di sebuah unit. Nomor anggota berurutan per koperasi.
 *   NIK tidak disimpan, karena data yang tidak diperlukan sebaiknya tidak dikumpulkan.
 * - savings_transactions: buku besar simpanan. Setoran bernilai positif, penarikan negatif.
 *   Saldo selalu dihitung dari buku besar, bukan disimpan langsung.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('cooperative_unit_id');
            $table->string('member_number', 20);
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->date('joined_at');
            $table->timestamps();

            $table->unique(['cooperative_id', 'member_number']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('cooperative_unit_id')->references('id')->on('cooperative_units');
        });

        Schema::create('savings_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('member_id');
            $table->enum('jenis', ['simpanan_pokok', 'simpanan_wajib', 'simpanan_sukarela']);
            $table->decimal('amount', 15, 2);
            $table->string('reference', 100)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['member_id', 'jenis']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('member_id')->references('id')->on('members');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_transactions');
        Schema::dropIfExists('members');
    }
};
