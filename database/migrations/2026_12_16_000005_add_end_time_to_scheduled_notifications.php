<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jam selesai latihan (opsional).
 *
 * `time` = jam mulai (dipakai menghitung waktu kirim pengingat).
 * `end_time` = jam selesai, hanya untuk isi pesan (`{jam_selesai}`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('scheduled_notifications', 'end_time')) {
            Schema::table('scheduled_notifications', function (Blueprint $table) {
                $table->time('end_time')->nullable()->after('time');
            });
        }

        if (Schema::hasTable('scheduled_notification_exceptions')
            && ! Schema::hasColumn('scheduled_notification_exceptions', 'end_time')) {
            Schema::table('scheduled_notification_exceptions', function (Blueprint $table) {
                $table->time('end_time')->nullable()->after('training_time');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('scheduled_notifications', 'end_time')) {
            Schema::table('scheduled_notifications', function (Blueprint $table) {
                $table->dropColumn('end_time');
            });
        }

        if (Schema::hasTable('scheduled_notification_exceptions')
            && Schema::hasColumn('scheduled_notification_exceptions', 'end_time')) {
            Schema::table('scheduled_notification_exceptions', function (Blueprint $table) {
                $table->dropColumn('end_time');
            });
        }
    }
};
