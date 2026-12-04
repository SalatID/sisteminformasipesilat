<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Varian tarif yang dipakai seorang coach.
 *
 * Ditambahkan nullable dulu agar backfill di migrasi berikutnya bisa berjalan;
 * kolom baru dijadikan NOT NULL setelah semua coach punya varian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coachs', function (Blueprint $table) {
            $table->uuid('ts_variant_id')->nullable()->after('ts_id');
            $table->index('ts_variant_id');
            $table->foreign('ts_variant_id')->references('id')->on('ts_variants');
        });
    }

    public function down(): void
    {
        Schema::table('coachs', function (Blueprint $table) {
            $table->dropForeign(['ts_variant_id']);
            $table->dropIndex(['ts_variant_id']);
            $table->dropColumn('ts_variant_id');
        });
    }
};