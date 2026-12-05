<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peran, hak akses, dan registri database regional.
 *
 * Catatan keamanan: kredensial database regional disimpan dalam bentuk terenkripsi
 * (kolom encrypted_credentials). Nilai yang dienkripsi tidak pernah dikirim ke frontend.
 */
return new class extends Migration
{
    protected $connection = 'kopdes_national';

    public function up(): void
    {
        Schema::connection($this->connection)->create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('label', 120);
            $table->timestamps();
        });

        Schema::connection($this->connection)->create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->timestamps();
        });

        Schema::connection($this->connection)->create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();

            $table->primary(['role_id', 'permission_id']);
        });

        // Peran selalu diberikan dalam satu cakupan (scope): nasional, provinsi, atau organisasi tertentu.
        Schema::connection($this->connection)->create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('scope_type', 30)->default('national');
            $table->string('scope_code', 40)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'role_id', 'scope_type', 'scope_code'], 'user_roles_unique_scope');
        });

        Schema::connection($this->connection)->create('regional_databases', function (Blueprint $table) {
            $table->id();
            $table->string('province_code', 4);
            $table->string('name', 120);
            $table->string('connection_name', 80)->unique();
            $table->enum('status', ['aktif', 'nonaktif', 'maintenance'])->default('aktif');
            $table->timestamp('last_health_check_at')->nullable();
            $table->timestamps();

            $table->foreign('province_code')->references('code')->on('provinces');
        });

        Schema::connection($this->connection)->create('regional_database_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regional_database_id')->constrained('regional_databases')->cascadeOnDelete();
            $table->text('encrypted_credentials');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('regional_database_credentials');
        Schema::connection($this->connection)->dropIfExists('regional_databases');
        Schema::connection($this->connection)->dropIfExists('user_roles');
        Schema::connection($this->connection)->dropIfExists('role_permissions');
        Schema::connection($this->connection)->dropIfExists('permissions');
        Schema::connection($this->connection)->dropIfExists('roles');
    }
};
