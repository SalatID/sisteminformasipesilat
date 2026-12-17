<?php

namespace Tests\Feature;

use App\Models\ScheduledNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesScheduledNotificationDatabase;
use Tests\TestCase;

/**
 * Regresi: migrasi fitur reminder harus aman dijalankan pada database
 * produksi yang sempat berhenti di tengah migrasi (tabel sudah ada, foreign
 * key / index / kolom belum) — kasus "Table already exists" saat deploy.
 */
class ScheduledNotificationMigrationTest extends TestCase
{
    use UsesScheduledNotificationDatabase;

    private const MIGRATIONS = [
        '2026_12_16_000001_create_scheduled_notification_reminders_table',
        '2026_12_16_000002_create_scheduled_notification_exceptions_table',
        '2026_12_16_000003_add_location_and_reminder_id_to_scheduled_notifications',
        '2026_12_16_000004_cutover_scheduled_notifications_to_reminders',
        '2026_12_16_000005_add_end_time_to_scheduled_notifications',
        '2026_12_16_000006_add_announcement_messages_to_scheduled_notifications',
        '2026_12_16_000007_merge_day_into_date_variable',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareScheduledNotificationDatabase();
    }

    private function runMigrations(): void
    {
        foreach (self::MIGRATIONS as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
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
    private function foreignKeyColumns(string $table): array
    {
        return collect(DB::select(
            'SELECT COLUMN_NAME AS column_name FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table],
        ))->pluck('column_name')->unique()->values()->all();
    }

    public function test_migrations_survive_a_partially_applied_production_state(): void
    {
        // Simulasi sisa percobaan migrasi lama: tabel ada, tetapi FK dan
        // unique index belum terbentuk.
        Schema::table('scheduled_notification_reminders', function (Blueprint $table) {
            $table->dropForeign('snr_schedule_fk');
        });

        Schema::table('scheduled_notification_reminders', function (Blueprint $table) {
            $table->dropUnique('snr_schedule_offset_unique');
        });

        // Kolom dari migrasi berikutnya juga belum ada.
        Schema::table('scheduled_notifications', function (Blueprint $table) {
            $table->dropColumn(['end_time', 'holiday_message', 'change_message']);
        });

        // Data jadwal lama tidak boleh hilang.
        $schedule = ScheduledNotification::create([
            'code' => 'TCMAS',
            'name' => 'TC Masjid Al Firdaus',
            'location' => 'Masjid Al Firdaus',
            'message' => 'Latihan {tanggal}',
            'time' => '19:35:00',
            'days_of_week' => [3, 5],
            'start_date' => '2026-12-16',
            'is_active' => true,
        ]);

        $schedule->reminders()->create(['offset_minutes' => 1440, 'sort_order' => 0]);

        // Inilah yang dulu gagal di produksi: "Table already exists".
        $this->runMigrations();

        $this->assertTrue(Schema::hasTable('scheduled_notification_reminders'));
        $this->assertTrue(Schema::hasTable('scheduled_notification_exceptions'));
        $this->assertContains('snr_schedule_offset_unique', $this->indexNames('scheduled_notification_reminders'));
        $this->assertContains('scheduled_notification_id', $this->foreignKeyColumns('scheduled_notification_reminders'));
        $this->assertContains('reminder_id', $this->foreignKeyColumns('scheduled_notification_runs'));
        $this->assertContains('snr_reminder_activity_unique', $this->indexNames('scheduled_notification_runs'));

        foreach (['location', 'end_time', 'holiday_message', 'change_message'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('scheduled_notifications', $column),
                "Kolom {$column} tidak dipulihkan.",
            );
        }

        $this->assertTrue(Schema::hasColumn('scheduled_notification_exceptions', 'end_time'));
        $this->assertSame(1, $schedule->reminders()->count());
        $this->assertSame(1440, (int) $schedule->reminders()->first()->offset_minutes);
    }

    public function test_running_migrations_twice_changes_nothing(): void
    {
        $schedule = ScheduledNotification::create([
            'code' => 'TCDUA',
            'name' => 'TC Uji Dua',
            'message' => 'Latihan {tanggal}',
            'time' => '19:30:00',
            'days_of_week' => [3],
            'start_date' => '2026-12-16',
            'is_active' => true,
        ]);

        $schedule->reminders()->create(['offset_minutes' => 60, 'sort_order' => 0]);

        $columnsBefore = Schema::getColumnListing('scheduled_notifications');

        $this->runMigrations();
        $this->runMigrations();

        $this->assertSame($columnsBefore, Schema::getColumnListing('scheduled_notifications'));
        $this->assertSame(1, $schedule->reminders()->count());
        $this->assertSame(
            ['snr_schedule_offset_unique'],
            array_values(array_filter(
                $this->indexNames('scheduled_notification_reminders'),
                fn (string $name) => $name === 'snr_schedule_offset_unique',
            )),
        );
    }

    public function test_day_variable_is_merged_into_date_variable(): void
    {
        $schedule = ScheduledNotification::create([
            'code' => 'TCHARI',
            'name' => 'TC Uji Hari',
            'message' => 'Latihan {hari}, {tanggal} pukul {jam}',
            'holiday_message' => '{tanggal} {hari}',
            'change_message' => 'Pindah ke {HARI} {TANGGAL}',
            'time' => '19:30:00',
            'days_of_week' => [3],
            'start_date' => '2026-12-16',
            'is_active' => true,
        ]);

        (require database_path('migrations/2026_12_16_000007_merge_day_into_date_variable.php'))->up();

        $fresh = $schedule->fresh();
        $this->assertSame('Latihan {tanggal} pukul {jam}', $fresh->message);
        $this->assertSame('{tanggal}', $fresh->holiday_message);
        $this->assertSame('Pindah ke {tanggal}', $fresh->change_message);
    }
}