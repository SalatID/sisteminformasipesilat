<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengingat (reminder) milik satu jadwal latihan.
 *
 * Satu jadwal boleh punya beberapa pengingat; waktu kirim dihitung dari
 * waktu latihan dikurangi `offset_minutes` (10080 = H-7, 1440 = H-1,
 * 360 = H-6 jam).
 *
 * Idempoten: aman dijalankan bila tabel sudah ada karena percobaan migrasi
 * sebelumnya berhenti di tengah (CREATE TABLE berhasil, foreign key gagal).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scheduled_notification_reminders')) {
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

            return;
        }

        // Tabel sudah ada: lengkapi index & foreign key yang belum terbentuk.
        if (! in_array('snr_schedule_offset_unique', $this->indexNames('scheduled_notification_reminders'), true)
            && ! $this->hasDuplicateOffsets()) {
            Schema::table('scheduled_notification_reminders', function (Blueprint $table) {
                $table->unique(['scheduled_notification_id', 'offset_minutes'], 'snr_schedule_offset_unique');
            });
        }

        if (! $this->hasForeignKey('scheduled_notification_reminders', 'scheduled_notification_id')) {
            Schema::table('scheduled_notification_reminders', function (Blueprint $table) {
                $table->foreign('scheduled_notification_id', 'snr_schedule_fk')
                    ->references('id')
                    ->on('scheduled_notifications')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_notification_reminders');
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
            'SELECT COLUMN_NAME AS column_name FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table],
        ))->pluck('column_name')->unique()->values()->all();
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        return in_array($column, $this->foreignKeys($table), true);
    }

    private function hasDuplicateOffsets(): bool
    {
        return DB::table('scheduled_notification_reminders')
            ->select('scheduled_notification_id', 'offset_minutes')
            ->groupBy('scheduled_notification_id', 'offset_minutes')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->isNotEmpty();
    }
};