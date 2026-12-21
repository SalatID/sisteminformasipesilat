<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat PJ (penanggung jawab) unit per periode.
 *
 * Rencana: `docs/rencana-implementasi-persentase-kehadiran-pj.md` Rev 4.
 *
 * Satu baris = satu episode: PJ `pj_id` bertugas di unit `unit_id` mulai
 * `effective_from` s.d. `effective_to` (null = masih aktif).
 * - `source`: `initial` (episode awal), `backfill_kontribusi` (dari
 *   contribution_details.is_pj), `update_unit` (dicatat saat pj_id unit diubah).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('unit_pj_histories')) {
            return;
        }

        Schema::create('unit_pj_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('unit_id');
            $table->uuid('pj_id');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('source', 32)->default('initial');
            $table->string('created_by', 36)->nullable();
            $table->timestamps();

            $table->index(['unit_id', 'effective_from']);
            $table->index(['unit_id', 'effective_to']);
            $table->index('pj_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_pj_histories');
    }
};
