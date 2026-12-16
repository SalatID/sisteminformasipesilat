<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengingat (reminder) milik satu jadwal latihan.
 *
 * Satu jadwal boleh punya beberapa pengingat; waktu kirim dihitung dari
 * waktu latihan dikurangi `offset_minutes` (10080 = H-7, 1440 = H-1,
 * 360 = H-6 jam).
 *
 * Migrasi ini aditif: tabel lama tidak diubah sehingga fitur versi
 * sebelumnya tetap berjalan sampai cutover selesai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_notification_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('scheduled_notification_id')
                ->constrained('scheduled_notifications', null, 'snr_schedule_fk')
                ->cascadeOnDelete();
            $table->unsignedInteger('offset_minutes');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['scheduled_notification_id', 'offset_minutes'], 'snr_schedule_offset_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_notification_reminders');
    }
};
