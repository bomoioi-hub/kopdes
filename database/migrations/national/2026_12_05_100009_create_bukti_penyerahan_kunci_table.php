<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bukti penyerahan fisik perangkat kunci. Setiap penyerahan (terbit) atau pengembalian (kembali) dicatat dengan
 * nomor berita acara, sehingga ada jejak tertulis selain data elektronik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bukti_penyerahan_kunci', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->uuid('organization_id');
            $table->enum('jenis', ['terbit', 'kembali']);
            $table->string('nomor_berita', 100);
            $table->date('tanggal');
            $table->text('catatan')->nullable();
            $table->unsignedBigInteger('dicatat_oleh_user_id');
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('dicatat_oleh_user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bukti_penyerahan_kunci');
    }
};
