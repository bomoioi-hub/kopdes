<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak tindakan sensitif: pemberian peran, penerbitan dan pencabutan kunci serta token, dan tutup buku.
 * Tabel ini hanya ditambah, tidak pernah diubah atau dihapus oleh aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('kopdes_national')->create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pelaku_user_id')->nullable()->index();
            $table->string('aksi', 64)->index();
            $table->string('tipe_target', 64)->nullable();
            $table->string('id_target', 64)->nullable();
            $table->json('rincian')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::connection('kopdes_national')->dropIfExists('audit_log');
    }
};
