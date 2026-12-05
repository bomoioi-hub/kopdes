<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Struktur organisasi koperasi: koperasi induk dan unit (desa/kelurahan).
 *
 * Hubungan induk-unit disimpan dua kali:
 * - kolom parent_id pada organizations, untuk melihat atasan langsung.
 * - tabel organization_hierarchy, untuk menelusuri seluruh bawahan dengan cepat (closure table).
 */
return new class extends Migration
{
    protected $connection = 'kopdes_national';

    public function up(): void
    {
        Schema::connection($this->connection)->create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->enum('type', ['kopdes_induk', 'kopdes_unit']);
            $table->string('name', 150);
            $table->string('village_code', 16)->nullable();
            $table->string('province_code', 4);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->foreign('parent_id')->references('id')->on('organizations');
            $table->foreign('village_code')->references('code')->on('villages');
            $table->foreign('province_code')->references('code')->on('provinces');
        });

        Schema::connection($this->connection)->create('organization_hierarchy', function (Blueprint $table) {
            $table->uuid('ancestor_id');
            $table->uuid('descendant_id');
            $table->unsignedInteger('depth');

            $table->primary(['ancestor_id', 'descendant_id']);
            $table->foreign('ancestor_id')->references('id')->on('organizations');
            $table->foreign('descendant_id')->references('id')->on('organizations');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('organization_hierarchy');
        Schema::connection($this->connection)->dropIfExists('organizations');
    }
};
