<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan tanggal kegiatan terpisah dari waktu kirim.
 *
 * Sebelum fitur "kirim H-N", `occurrence_at` = tanggal kegiatan = waktu kirim.
 * Dengan jarak kirim (mis. H-1), `occurrence_at` menjadi waktu kirim (dipakai
 * runner) sedangkan `activity_at` tetap tanggal kegiatan (dipakai template
 * pesan). Run lama diisi `activity_at = occurrence_at` agar riwayat tidak
 * berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_notification_runs', function (Blueprint $table) {
            $table->dateTime('activity_at')->nullable()->after('occurrence_at');
        });

        DB::table('scheduled_notification_runs')
            ->whereNull('activity_at')
            ->update(['activity_at' => DB::raw('occurrence_at')]);
    }

    public function down(): void
    {
        Schema::table('scheduled_notification_runs', function (Blueprint $table) {
            $table->dropColumn('activity_at');
        });
    }
};
