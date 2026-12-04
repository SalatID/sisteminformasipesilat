<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Varian tarif per jenjang tingkatan sabuk.
 *
 * `ts` tetap menjadi identitas jenjang (nama, alias, sequence). Tarif
 * (multiplier) dipindah ke tabel ini supaya satu jenjang bisa punya beberapa
 * tarif — saat ini hanya ST yang punya dua: A = 1.00 dan B = 0.50.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ts_variants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ts_id');
            $table->string('code', 8);
            $table->string('label', 50)->nullable();
            $table->decimal('multiplier', 5, 2);
            $table->timestamps();

            $table->unique(['ts_id', 'code']);
            $table->foreign('ts_id')->references('id')->on('ts')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ts_variants');
    }
};
