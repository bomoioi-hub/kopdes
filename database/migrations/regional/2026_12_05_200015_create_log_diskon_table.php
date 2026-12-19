<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan setiap diskon yang diberikan. Diskon hanya boleh diberikan oleh manajer unit (admin unit), dan setiap
 * pemberiannya tercatat beserta alasan, nilai, dan persentasenya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_diskon', function (Blueprint $table) {
            $table->id();
            $table->uuid('cooperative_unit_id');
            $table->uuid('sale_id');
            $table->unsignedBigInteger('kasir_user_id');
            $table->decimal('diskon', 15, 2);
            $table->decimal('persen', 5, 2);
            $table->string('alasan', 255);
            $table->timestamp('created_at')->nullable();

            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_diskon');
    }
};
