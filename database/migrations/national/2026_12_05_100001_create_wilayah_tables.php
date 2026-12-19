<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel wilayah Indonesia: provinsi, kabupaten/kota, kecamatan, dan desa/kelurahan.
 * Kode wilayah memakai kode resmi (string) agar mudah dicocokkan dengan sumber data pemerintah.
 */
return new class extends Migration
{
    protected $connection = 'kopdes_national';

    public function up(): void
    {
        Schema::connection($this->connection)->create('provinces', function (Blueprint $table) {
            $table->string('code', 4)->primary();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::connection($this->connection)->create('regencies', function (Blueprint $table) {
            $table->string('code', 8)->primary();
            $table->string('province_code', 4);
            $table->string('name', 120);
            $table->timestamps();

            $table->foreign('province_code')->references('code')->on('provinces');
        });

        Schema::connection($this->connection)->create('districts', function (Blueprint $table) {
            $table->string('code', 12)->primary();
            $table->string('regency_code', 8);
            $table->string('name', 120);
            $table->timestamps();

            $table->foreign('regency_code')->references('code')->on('regencies');
        });

        Schema::connection($this->connection)->create('villages', function (Blueprint $table) {
            $table->string('code', 16)->primary();
            $table->string('district_code', 12);
            $table->string('name', 120);
            $table->timestamps();

            $table->foreign('district_code')->references('code')->on('districts');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('villages');
        Schema::connection($this->connection)->dropIfExists('districts');
        Schema::connection($this->connection)->dropIfExists('regencies');
        Schema::connection($this->connection)->dropIfExists('provinces');
    }
};
