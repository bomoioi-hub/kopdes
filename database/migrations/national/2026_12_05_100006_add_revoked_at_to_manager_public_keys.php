<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menandai kunci manajer yang sudah dicabut, misalnya karena manajer berhenti atau perangkat kunci hilang.
 * Kunci yang dicabut tidak lagi dipakai untuk memverifikasi paket transfer baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manager_public_keys', function (Blueprint $table) {
            $table->timestamp('revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('manager_public_keys', function (Blueprint $table) {
            $table->dropColumn('revoked_at');
        });
    }
};
