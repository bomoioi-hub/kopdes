<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identitas koperasi di database regional: koperasi induk, unit, pengguna koperasi, dan pengaturannya.
 *
 * Catatan: migrasi ini tidak menentukan koneksi sendiri. Koneksi dipilih saat dijalankan
 * dengan opsi --database, sehingga migrasi yang sama bisa dipakai untuk setiap database regional.
 *
 * Kolom organization_id menyimpan UUID dari tabel organizations di database nasional.
 * Karena berada di database berbeda, relasinya tidak dibuat sebagai foreign key dan
 * harus dijaga oleh layanan aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cooperatives', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->unique();
            $table->string('name', 150);
            $table->string('province_code', 4);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();
        });

        Schema::create('cooperative_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->uuid('organization_id')->unique();
            $table->string('village_code', 16);
            $table->string('name', 150);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });

        Schema::create('cooperative_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('national_user_id');
            $table->string('name', 120);
            $table->uuid('cooperative_id')->nullable();
            $table->uuid('cooperative_unit_id')->nullable();
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->unique(['national_user_id', 'cooperative_id', 'cooperative_unit_id'], 'cooperative_users_unique');
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
            $table->foreign('cooperative_unit_id')->references('id')->on('cooperative_units');
        });

        Schema::create('cooperative_settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('cooperative_id');
            $table->string('key', 80);
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['cooperative_id', 'key']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cooperative_settings');
        Schema::dropIfExists('cooperative_users');
        Schema::dropIfExists('cooperative_units');
        Schema::dropIfExists('cooperatives');
    }
};
