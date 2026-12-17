<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom pendukung model reminder:
 *  - `scheduled_notifications.location` = teks tempat latihan (boleh berisi
 *    link Maps) yang dipakai variabel `{tempat}`,
 *  - `scheduled_notification_runs.reminder_id` = pengingat mana yang
 *    menghasilkan run ini.
 *
 * Keduanya nullable agar data & kode lama tetap berjalan sampai cutover.
 * Idempoten: setiap kolom/index/FK dicek dulu sebelum dibuat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('scheduled_notifications', 'location')) {
            Schema::table('scheduled_notifications', function (Blueprint $table) {
                $table->text('location')->nullable()->after('name');
            });
        }

        if (! Schema::hasColumn('scheduled_notification_runs', 'reminder_id')) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->foreignUuid('reminder_id')
                    ->nullable()
                    ->after('scheduled_notification_id')
                    ->constrained('scheduled_notification_reminders', null, 'snr_run_reminder_fk')
                    ->cascadeOnDelete();
            });
        } elseif (! $this->hasForeignKey('scheduled_notification_runs', 'reminder_id')) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->foreign('reminder_id', 'snr_run_reminder_fk')
                    ->references('id')
                    ->on('scheduled_notification_reminders')
                    ->cascadeOnDelete();
            });
        }

        $indexes = $this->indexNames('scheduled_notification_runs');

        if (! in_array('snr_reminder_activity_unique', $indexes, true)) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->unique(['reminder_id', 'activity_at'], 'snr_reminder_activity_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('scheduled_notification_runs', function (Blueprint $table) {
            if (in_array('snr_reminder_activity_unique', $this->indexNames('scheduled_notification_runs'), true)) {
                $table->dropUnique('snr_reminder_activity_unique');
            }

            if ($this->hasForeignKey('scheduled_notification_runs', 'reminder_id')) {
                $table->dropForeign('snr_run_reminder_fk');
            }

            if (Schema::hasColumn('scheduled_notification_runs', 'reminder_id')) {
                $table->dropColumn('reminder_id');
            }
        });

        Schema::table('scheduled_notifications', function (Blueprint $table) {
            if (Schema::hasColumn('scheduled_notifications', 'location')) {
                $table->dropColumn('location');
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function indexNames(string $table): array
    {
        return collect(DB::select('SHOW INDEX FROM `'.$table.'`'))
            ->pluck('Key_name')
            ->unique()
            ->values()
            ->all();
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        $columns = collect(DB::select(
            'SELECT COLUMN_NAME AS column_name FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table],
        ))->pluck('column_name')->unique()->values()->all();

        return in_array($column, $columns, true);
    }
};