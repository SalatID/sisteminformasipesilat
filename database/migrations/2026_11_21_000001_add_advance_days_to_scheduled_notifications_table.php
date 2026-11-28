<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jarak pengiriman notifikasi terhadap tanggal kegiatan.
 *
 * `advance_days = 1` berarti jadwal tanggal 22 November dikirim 21 November
 * (H-1). Nilai 0 (default) mempertahankan perilaku lama: dikirim pada tanggal
 * kegiatan. Disimpan per jadwal agar bisa diubah kapan saja dari form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->unsignedTinyInteger('advance_days')->default(0)->after('end_date')->index();
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->dropIndex(['advance_days']);
            $table->dropColumn('advance_days');
        });
    }
};
