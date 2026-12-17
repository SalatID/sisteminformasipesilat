<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Cutover ke model reminder:
 *  - kolom lama yang tidak dipakai lagi dihapus,
 *  - jadwal lama diberi satu pengingat hasil konversi `advance_days`,
 *  - run lama dibiarkan sebagai riwayat (reminder_id NULL) dan tidak
 *    diproses runner.
 *
 * Ditulis defensif (cek kolom/index/FK) agar aman dijalankan pada database
 * yang sempat berhenti di tengah migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('scheduled_notifications', 'advance_days')) {
            $now = now();

            foreach (DB::table('scheduled_notifications')->orderBy('id')->get(['id', 'advance_days']) as $row) {
                $exists = DB::table('scheduled_notification_reminders')
                    ->where('scheduled_notification_id', $row->id)
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('scheduled_notification_reminders')->insert([
                    'id' => (string) Str::uuid(),
                    'scheduled_notification_id' => $row->id,
                    'offset_minutes' => max(1, ((int) ($row->advance_days ?? 0)) * 1440),
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $oldColumns = array_values(array_filter(
            ['chat_id', 'chat_label', 'frequency', 'monthly_mode', 'dates_of_month', 'weeks_of_month', 'advance_days', 'holiday_message'],
            fn (string $column) => Schema::hasColumn('scheduled_notifications', $column),
        ));

        if ($oldColumns !== []) {
            Schema::table('scheduled_notifications', function (Blueprint $table) use ($oldColumns) {
                $table->dropColumn($oldColumns);
            });
        }

        $indexes = $this->indexNames('scheduled_notification_runs');
        $foreignKeys = $this->foreignKeys('scheduled_notification_runs');

        if (! in_array('snr_schedule_fk_index', $indexes, true)) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->index('scheduled_notification_id', 'snr_schedule_fk_index');
            });
        }

        if (in_array('sched_runs_schedule_occurrence_unique', $indexes, true)) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->dropUnique('sched_runs_schedule_occurrence_unique');
            });
        }

        if (in_array('snr_run_reminder_fk', $foreignKeys, true)) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->dropForeign('snr_run_reminder_fk');
            });
        }

        // Pasang ulang FK dengan nullOnDelete agar riwayat run tidak ikut
        // terhapus saat pengingat diubah — hanya bila belum ada FK lain.
        if (! in_array('reminder_id', $this->foreignKeyColumns('scheduled_notification_runs'), true)) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->foreign('reminder_id')
                    ->references('id')
                    ->on('scheduled_notification_reminders')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('scheduled_notification_runs', 'offset_minutes')) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) {
                $table->unsignedInteger('offset_minutes')->nullable()->after('reminder_id');
            });
        }

        $dropColumns = array_values(array_filter(
            ['public_code', 'cancelled_by', 'cancel_source', 'announced_at', 'announcement_message_id'],
            fn (string $column) => Schema::hasColumn('scheduled_notification_runs', $column),
        ));

        if ($dropColumns !== []) {
            Schema::table('scheduled_notification_runs', function (Blueprint $table) use ($dropColumns) {
                $table->dropColumn($dropColumns);
            });
        }
    }

    public function down(): void
    {
        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->string('chat_id', 64)->nullable();
            $table->string('chat_label', 120)->nullable();
            $table->string('frequency', 10)->default('weekly');
            $table->string('monthly_mode', 10)->nullable();
            $table->json('dates_of_month')->nullable();
            $table->json('weeks_of_month')->nullable();
            $table->unsignedTinyInteger('advance_days')->default(0);
            $table->text('holiday_message')->nullable();
        });

        Schema::table('scheduled_notification_runs', function (Blueprint $table) {
            $table->string('public_code', 32)->nullable();
            $table->string('cancelled_by', 64)->nullable();
            $table->string('cancel_source', 10)->nullable();
            $table->dateTime('announced_at')->nullable();
            $table->string('announcement_message_id', 128)->nullable();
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

    /**
     * @return array<int, string>
     */
    private function foreignKeys(string $table): array
    {
        return collect(DB::select(
            'SELECT CONSTRAINT_NAME AS name FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table],
        ))->pluck('name')->values()->all();
    }

    /**
     * @return array<int, string>
     */
    private function foreignKeyColumns(string $table): array
    {
        return collect(DB::select(
            'SELECT COLUMN_NAME AS column_name FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table],
        ))->pluck('column_name')->unique()->values()->all();
    }
};
