<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak serah terima kunci saat manajer diganti. Setiap penggantian mencatat kapan kunci manajer lama dikembalikan
 * dan kapan kunci untuk pengganti diterbitkan. Dengan begitu, tidak ada pengganti yang menerima kunci tanpa
 * pengembalian kunci lama yang tercatat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manajer_serah_terima', function (Blueprint $table) {
            $table->id();
            $table->uuid('organization_id');
            $table->unsignedBigInteger('user_lama_id');
            $table->unsignedBigInteger('user_pengganti_id');
            $table->timestamp('kunci_dikembalikan_at');
            $table->timestamp('kunci_diterbitkan_at');
            $table->timestamps();

            $table->foreign('user_lama_id')->references('id')->on('users');
            $table->foreign('user_pengganti_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manajer_serah_terima');
    }
};
