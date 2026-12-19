<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('kopdes_local')->table('local_sales', function (Blueprint $table) {
            $table->decimal('discount', 15, 2)->default(0);
            $table->string('alasan_diskon', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('kopdes_local')->table('local_sales', function (Blueprint $table) {
            $table->dropColumn(['discount', 'alasan_diskon']);
        });
    }
};
