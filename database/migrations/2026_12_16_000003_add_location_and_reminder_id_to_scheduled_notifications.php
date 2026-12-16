<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom pendukung model reminder:
 *  - `scheduled_notifications.location` = teks tempat latihan (boleh berisi
 *    link Maps) yang dipakai variabel `{tempat}`,
 *  - `scheduled_notification_runs.reminder_id` = pengingat mana yang
 *    menghasilkan run ini.
 *
 * Keduanya nullable agar data & kode lama tetap berjalan sampai cutover.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->text('location')->nullable()->after('name');
        });

        Schema::table('scheduled_notification_runs', function (Blueprint $table) {
            $table->foreignUuid('reminder_id')
                ->nullable()
                ->after('scheduled_notification_id')
                ->constrained('scheduled_notification_reminders', null, 'snr_run_reminder_fk')
                ->cascadeOnDelete();

            $table->unique(['reminder_id', 'activity_at'], 'snr_reminder_activity_unique');
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_notification_runs', function (Blueprint $table) {
            $table->dropUnique('snr_reminder_activity_unique');
            $table->dropForeign('snr_run_reminder_fk');
            $table->dropColumn('reminder_id');
        });

        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
