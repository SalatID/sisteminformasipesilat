<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengecualian per tanggal latihan.
 *
 * Satu baris menutup tiga kasus:
 *  - jam dan/atau tempat berubah untuk satu tanggal (`training_time`,
 *    `location`),
 *  - tanggal libur (`cancelled_at`; planner tidak membuat pengingat lagi),
 *  - tanggal latihan tambahan di luar pola (`is_extra`), mis. pindah hari.
 *
 * Metadata pembatalan lewat WhatsApp (`/cancel-schedule`) disimpan di sini
 * karena pembatalan bekerja per tanggal, bukan per pengingat.
 *
 * Idempoten: tabel yang sudah ada (sisa migrasi gagal) dilengkapi index/FK-nya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scheduled_notification_exceptions')) {
            Schema::create('scheduled_notification_exceptions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('scheduled_notification_id')
                    ->constrained('scheduled_notifications', null, 'sne_schedule_fk')
                    ->cascadeOnDelete();
                $table->date('activity_date');
                $table->time('training_time')->nullable();
                $table->text('location')->nullable();
                $table->string('note', 255)->nullable();

                // Tanggal tambahan di luar pola hari jadwal (pindah hari).
                $table->boolean('is_extra')->default(false);

                // Pembatalan (libur) per tanggal.
                $table->dateTime('cancelled_at')->nullable();
                $table->string('cancel_source', 10)->nullable();  // webhook|web|system
                $table->string('cancelled_by', 64)->nullable();
                $table->dateTime('announced_at')->nullable();
                $table->string('announcement_message_id', 128)->nullable();
                $table->unsignedTinyInteger('announce_attempts')->default(0);

                // Pemberitahuan perubahan jam/tempat.
                $table->dateTime('change_announced_at')->nullable();

                $table->timestamps();

                $table->unique(['scheduled_notification_id', 'activity_date'], 'sne_schedule_date_unique');
                $table->index(['announced_at', 'cancelled_at'], 'sne_announce_index');
            });

            return;
        }

        if (! in_array('sne_schedule_date_unique', $this->indexNames('scheduled_notification_exceptions'), true)
            && ! $this->hasDuplicateDates()) {
            Schema::table('scheduled_notification_exceptions', function (Blueprint $table) {
                $table->unique(['scheduled_notification_id', 'activity_date'], 'sne_schedule_date_unique');
            });
        }

        if (! $this->hasForeignKey('scheduled_notification_exceptions', 'scheduled_notification_id')) {
            Schema::table('scheduled_notification_exceptions', function (Blueprint $table) {
                $table->foreign('scheduled_notification_id', 'sne_schedule_fk')
                    ->references('id')
                    ->on('scheduled_notifications')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_notification_exceptions');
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

    private function hasDuplicateDates(): bool
    {
        return DB::table('scheduled_notification_exceptions')
            ->select('scheduled_notification_id', 'activity_date')
            ->groupBy('scheduled_notification_id', 'activity_date')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->isNotEmpty();
    }
};