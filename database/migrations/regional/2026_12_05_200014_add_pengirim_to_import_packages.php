<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun kasir pengirim paket, agar tanda terima bisa mencantumkan siapa yang mengirim penjualan tersebut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_packages', function (Blueprint $table) {
            $table->unsignedBigInteger('pengirim_user_id')->nullable()->after('cooperative_unit_id');
        });
    }

    public function down(): void
    {
        Schema::table('import_packages', function (Blueprint $table) {
            $table->dropColumn('pengirim_user_id');
        });
    }
};
