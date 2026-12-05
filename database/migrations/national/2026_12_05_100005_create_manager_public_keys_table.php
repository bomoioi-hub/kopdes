<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci publik setiap manajer kopdes, dipakai untuk memverifikasi tanda tangan dan mengenkripsi paket transfer.
 *
 * Hanya kunci publik yang disimpan di sini. Kunci privat tetap berada di perangkat manajer masing-masing.
 * Satu akun hanya memiliki satu pasang kunci aktif. Pendaftaran ulang menggantikan kunci lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manager_public_keys', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('sign_public_key', 64);
            $table->string('box_public_key', 64);
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manager_public_keys');
    }
};
