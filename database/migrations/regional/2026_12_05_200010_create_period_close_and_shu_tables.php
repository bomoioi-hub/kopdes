<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tutup buku tahunan dan pembagian SHU di database regional.
 *
 * - journal_entries.jenis: 'biasa' untuk transaksi, 'penutup' untuk jurnal penutup pendapatan dan beban,
 *   'pembagian' untuk jurnal pembagian SHU. Laba rugi hanya membaca jenis 'biasa', supaya jurnal penutup
 *   tidak mengurangi pendapatan yang sudah dilaporkan.
 * - fiscal_periods: satu baris per tahun yang sudah ditutup. Tahun yang sudah ditutup tidak bisa ditutup lagi.
 * - shu_allocations: pembagian SHU per kategori. member_shu: bagian jasa anggota per orang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->enum('jenis', ['biasa', 'penutup', 'pembagian'])->default('biasa')->after('reference');
        });

        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cooperative_id');
            $table->unsignedSmallInteger('year');
            $table->decimal('laba_bersih', 15, 2);
            $table->decimal('shu_dibagi', 15, 2)->default(0);
            $table->unsignedBigInteger('closed_by');
            $table->timestamp('closed_at');
            $table->timestamps();

            $table->unique(['cooperative_id', 'year']);
            $table->foreign('cooperative_id')->references('id')->on('cooperatives');
        });

        Schema::create('shu_allocations', function (Blueprint $table) {
            $table->id();
            $table->uuid('fiscal_period_id');
            $table->string('kategori', 40);
            $table->decimal('jumlah', 15, 2);
            $table->timestamps();

            $table->foreign('fiscal_period_id')->references('id')->on('fiscal_periods');
        });

        Schema::create('member_shu', function (Blueprint $table) {
            $table->id();
            $table->uuid('fiscal_period_id');
            $table->uuid('member_id');
            $table->decimal('jumlah', 15, 2);
            $table->timestamps();

            $table->foreign('fiscal_period_id')->references('id')->on('fiscal_periods');
            $table->foreign('member_id')->references('id')->on('members');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_shu');
        Schema::dropIfExists('shu_allocations');
        Schema::dropIfExists('fiscal_periods');

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropColumn('jenis');
        });
    }
};
